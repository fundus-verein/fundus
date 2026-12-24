<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Kassenbuch\Kontoauszug\Auszug;
use App\Kassenbuch\Kontoauszug\AuszugUngueltig;
use App\Kassenbuch\Kontoauszug\Camt053;
use App\Kassenbuch\Kontoauszug\Posten;
use App\Kassenbuch\Kontoauszug\Pruefung;
use App\Support\Anzeige;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Support\Facades\DB;

/**
 * Kontoauszug einlesen (Fachkonzept 10.7, Schritt 1): Datei aus dem Online-Banking hochladen,
 * Vorschau ansehen, einlesen. Jeder gebuchte Posten wird ein Kontoumsatz mit Herkunft „Import“
 * und steht danach auf der Klärungsliste, bis er gebucht ist.
 *
 * - Das Geldkonto ergibt sich aus der IBAN im Auszug; eine Datei kann mehrere Konten enthalten.
 * - Eine ZIP-Datei (so liefern viele Banken mehrere Tage auf einmal) wird ausgepackt.
 * - Schon eingelesene Posten erkennt Fundus am Importschlüssel und legt sie nicht noch einmal an.
 *   Darum darf man einen Zeitraum ruhig doppelt herunterladen.
 * - Jede XML-Datei mit neuen Umsätzen wird als Dokument „Kontoauszug“ abgelegt (11.7). So lässt
 *   sich jeder Umsatz bis zur Datei der Bank zurückverfolgen.
 * - Alles oder nichts: Hat ein Auszug einen Fehler, wird die ganze Datei nicht eingelesen.
 */
final class Kontoauszuege
{
    /** Schutz gegen übergroße ZIP-Dateien: so viele Einträge und so viel ausgepackter Inhalt. */
    private const int ZIP_HOECHSTENS_DATEIEN = 400;

    private const int ZIP_HOECHSTENS_BYTE = 50 * 1024 * 1024;

    private const int POSTEN_JE_INSERT = 1000;

    public function __construct(
        private readonly Camt053 $camt,
        private readonly Dokumente $dokumente,
        private readonly Kontoumsaetze $umsaetze,
    ) {}

    /**
     * Was beim Einlesen passieren würde, je Auszug.
     *
     * @return list<Pruefung>
     *
     * @throws AuszugUngueltig wenn die Datei nicht lesbar ist
     */
    public function vorschau(string $pfad, string $dateiname): array
    {
        $gesehen = [];
        $pruefungen = [];
        foreach ($this->dateien($pfad, $dateiname) as [$name, $xml]) {
            foreach ($this->camt->lesen($xml) as $auszug) {
                $pruefungen[] = $this->pruefen($name, $auszug, $gesehen);
            }
        }

        return $pruefungen;
    }

    /**
     * Einlesen. Scheitert mit einer Meldung, wenn die Vorschau einen Fehler zeigt.
     *
     * Der Bankabruf (App\Kassenbuch\Bankabruf) liest über denselben Weg ein; die Datei kam dann nicht von einer Person,
     * sondern vom Bank-Container: Eingangsweg „System“ und ein eigener Vorgang im Änderungsprotokoll.
     *
     * @return array{auszuege: int, neu: int, doppelt: int}
     */
    public function einlesen(string $pfad, string $dateiname, Eingangsweg $eingangsweg = Eingangsweg::Upload, string $vorgang = 'Kontoauszug einlesen'): array
    {
        return DB::transaction(function () use ($pfad, $dateiname, $eingangsweg, $vorgang): array {
            $pruefungen = $this->vorschau($pfad, $dateiname);
            $fehler = array_merge(...array_map(fn (Pruefung $p): array => $p->fehler, $pruefungen));
            if ($fehler !== []) {
                throw new \DomainException('Nichts eingelesen: '.implode(' ', array_unique($fehler)));
            }

            $xml = [];
            foreach ($this->dateien($pfad, $dateiname) as [$name, $inhalt]) {
                $xml[$name] = $inhalt;
            }

            $ergebnis = ['auszuege' => 0, 'neu' => 0, 'doppelt' => 0];
            $dokumente = [];
            foreach ($pruefungen as $p) {
                $ergebnis['doppelt'] += $p->doppelt;
                if ($p->neu === [] || $p->geldkontoId === null) {
                    continue;
                }
                $dokumente[$p->datei] ??= $this->ablegen($p, $xml[$p->datei], $eingangsweg);

                Kontext::vorgang(Aenderungsart::Import, Quelle::Import, $vorgang, bezug: $dateiname);
                $auszugId = (int) DB::table('kontoauszug')->insertGetId([
                    'geldkonto_id' => $p->geldkontoId,
                    'dokument_id' => $dokumente[$p->datei],
                    'kennung' => $p->auszug->kennung,
                    'auszugsnummer' => $p->auszug->auszugsnummer,
                    'von' => $p->auszug->von,
                    'bis' => $p->auszug->bis,
                    'anfangssaldo' => $p->auszug->anfangssaldo,
                    'endsaldo' => $p->auszug->endsaldo,
                ]);
                // In Stücken: Ein Insert darf höchstens 65.535 Parameter haben, bei 15 Spalten also gut 4.000 Posten (Fuzzing 30.11.2026, F5)
                foreach (array_chunk($p->neu, self::POSTEN_JE_INSERT) as $stueck) {
                    DB::table('kontoumsatz')->insert(array_map(fn (Posten $posten): array => [
                        'geldkonto_id' => $p->geldkontoId,
                        'buchungstag' => $posten->buchungstag,
                        'wertstellung' => $posten->wertstellung,
                        'betrag' => $posten->betrag,
                        'gegenpartei_name' => $posten->gegenparteiName,
                        'gegenpartei_iban_verschluesselt' => $posten->gegenparteiIban === null ? null : Iban::verschluesseln($posten->gegenparteiIban),
                        'gegenpartei_iban_suchwert' => $posten->gegenparteiIban === null ? null : Iban::suchwert($posten->gegenparteiIban),
                        'verwendungszweck' => $posten->verwendungszweck,
                        'bankreferenz' => $posten->bankreferenz,
                        'herkunft' => 'Import',
                        'kontoauszug_id' => $auszugId,
                        'importschluessel' => $posten->importschluessel,
                        'ende_zu_ende_referenz' => $posten->endeZuEndeReferenz,
                        'rueckgabegrund' => $posten->rueckgabegrund,
                        'bankgebuehr' => $posten->bankgebuehr,
                    ], $stueck));
                }

                $ergebnis['auszuege']++;
                $ergebnis['neu'] += count($p->neu);
            }
            Kassenbuchregeln::jetztPruefen();

            return $ergebnis;
        });
    }

    /** @param  array<string, true>  $gesehen  Importschlüssel je Konto, die in dieser Datei schon vorkamen */
    private function pruefen(string $datei, Auszug $auszug, array &$gesehen): Pruefung
    {
        $fehler = [];
        $hinweise = [];
        $zeitraum = Anzeige::datum($auszug->von).'–'.Anzeige::datum($auszug->bis);

        $konto = DB::table('geldkonto_zustand')->where('iban', $auszug->iban)
            ->orderByRaw('gueltig @> ?::date desc, lower(gueltig) desc', [$auszug->bis])
            ->first(['geldkonto_id', 'bezeichnung']);
        if ($konto === null) {
            return new Pruefung($datei, $auszug, null, null, [], 0,
                ["Zur IBAN {$auszug->iban} gibt es kein Geldkonto. Bitte die IBAN beim Geldkonto eintragen."], []);
        }
        $kontoId = (int) $konto->geldkonto_id;

        // Vollständig? Anfangssaldo plus alle gebuchten Posten muss den Endsaldo ergeben.
        $summe = array_sum(array_map(fn (Posten $p): int => Betrag::cent($p->betrag), $auszug->posten));
        if ($auszug->anfangssaldo !== null && $auszug->endsaldo !== null
            && Betrag::cent($auszug->anfangssaldo) + $summe !== Betrag::cent($auszug->endsaldo)) {
            $fehler[] = "Auszug {$zeitraum}: Anfangssaldo und Umsätze ergeben nicht den Endsaldo; die Datei ist unvollständig.";
        }

        $vorhanden = DB::table('kontoumsatz')->where('geldkonto_id', $kontoId)
            ->whereIn('importschluessel', array_map(fn (Posten $p): string => $p->importschluessel, $auszug->posten))
            ->pluck('importschluessel')->flip()->all();
        $neu = [];
        $doppelt = 0;
        foreach ($auszug->posten as $posten) {
            $schluessel = $kontoId.'|'.$posten->importschluessel;
            if (isset($vorhanden[$posten->importschluessel]) || isset($gesehen[$schluessel])) {
                $doppelt++;

                continue;
            }
            $gesehen[$schluessel] = true;
            $neu[] = $posten;
        }

        foreach (array_unique(array_map(fn (Posten $p): string => $p->buchungstag, $neu)) as $tag) {
            $jahr = DB::table('geschaeftsjahr')->whereRaw('zeitraum @> ?::date', [$tag])->first(['bezeichnung', 'status']);
            if ($jahr === null) {
                $fehler[] = 'Für den '.Anzeige::datum($tag).' gibt es kein Geschäftsjahr.';
                break;
            }
            if ($jahr->status === 'abgeschlossen') {
                $fehler[] = "Geschäftsjahr {$jahr->bezeichnung} ist abgeschlossen.";
                break;
            }
        }

        if ($doppelt > 0) {
            $hinweise[] = $doppelt === 1 ? '1 Umsatz ist schon eingelesen und wird übersprungen.'
                : "{$doppelt} Umsätze sind schon eingelesen und werden übersprungen.";
        }
        if ($auszug->ohneBetrag > 0) {
            $hinweise[] = $auszug->ohneBetrag === 1 ? '1 Posten über 0,00 € (Hinweis der Bank) wird nicht übernommen.'
                : "{$auszug->ohneBetrag} Posten über 0,00 € (Hinweise der Bank) werden nicht übernommen.";
        }
        if ($auszug->vorgemerkt > 0) {
            $hinweise[] = "{$auszug->vorgemerkt} vorgemerkte Umsätze (noch nicht gebucht) werden nicht übernommen.";
        }
        // Kontoabgleich am Rand (10.7): Passt der Anfangssaldo der Bank zum Bestand in Fundus?
        if ($auszug->anfangssaldo !== null && $neu !== []) {
            $vortag = date('Y-m-d', (int) strtotime($auszug->von.' -1 day'));
            $bestand = $this->umsaetze->bestand($kontoId, $vortag);
            if (Betrag::cent($bestand) !== Betrag::cent($auszug->anfangssaldo)) {
                $hinweise[] = 'Anfangssaldo laut Bank '.Anzeige::euro($auszug->anfangssaldo).', Bestand in Fundus am '
                    .Anzeige::datum($vortag).' '.Anzeige::euro($bestand).'. Fehlt ein früherer Auszug?';
            }
        }

        return new Pruefung($datei, $auszug, $kontoId, (string) $konto->bezeichnung, $neu, $doppelt, $fehler, $hinweise);
    }

    /**
     * Die XML-Dateien: die Datei selbst oder der Inhalt einer ZIP-Datei.
     *
     * @return list<array{0: string, 1: string}> [Dateiname, Inhalt]
     */
    private function dateien(string $pfad, string $dateiname): array
    {
        $inhalt = (string) file_get_contents($pfad);
        if (! str_starts_with($inhalt, "PK\x03\x04")) {
            return [[$dateiname, $inhalt]];
        }

        $zip = new \ZipArchive;
        if ($zip->open($pfad, \ZipArchive::RDONLY) !== true) {
            throw new AuszugUngueltig('Die ZIP-Datei lässt sich nicht öffnen.');
        }
        try {
            if ($zip->numFiles > self::ZIP_HOECHSTENS_DATEIEN) {
                throw new AuszugUngueltig('Die ZIP-Datei enthält zu viele Dateien.');
            }
            $dateien = [];
            $namen = [];
            $groesse = 0;
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $eintrag = $zip->statIndex($i);
                if ($eintrag === false || str_ends_with($eintrag['name'], '/') || ! str_ends_with(strtolower($eintrag['name']), '.xml')) {
                    continue;
                }
                $groesse += $eintrag['size'];
                if ($groesse > self::ZIP_HOECHSTENS_BYTE) {
                    throw new AuszugUngueltig('Die ZIP-Datei ist ausgepackt zu groß.');
                }
                $dateien[] = [self::eindeutig(basename($eintrag['name']), $namen), (string) $zip->getFromIndex($i)];
            }
        } finally {
            $zip->close();
        }
        if ($dateien === []) {
            throw new AuszugUngueltig('In der ZIP-Datei ist keine XML-Datei.');
        }
        usort($dateien, fn (array $a, array $b): int => strcmp($a[0], $b[0]));

        return $dateien;
    }

    /**
     * Ein Name, der in der ZIP-Datei nur einmal vorkommt. Banken legen gern je Monat einen Ordner mit derselben
     * „auszug.xml“ an; mit dem bloßen Dateinamen zeigten dann zwei Auszüge auf dieselbe Bankdatei und die zweite
     * wurde nie abgelegt (Fuzzing 30.11.2026, F3, Fachkonzept 10.7 Rückverfolgbarkeit).
     *
     * @param  array<string, true>  $namen  schon vergebene Namen
     */
    private static function eindeutig(string $name, array &$namen): string
    {
        $kandidat = $name;
        for ($nr = 2; isset($namen[strtolower($kandidat)]); $nr++) {
            $kandidat = pathinfo($name, PATHINFO_FILENAME)." ({$nr}).".pathinfo($name, PATHINFO_EXTENSION);
        }
        $namen[strtolower($kandidat)] = true;

        return $kandidat;
    }

    /** Die XML-Datei als Dokument „Kontoauszug“ ablegen (aus einer ZIP-Datei über eine Zwischendatei). */
    private function ablegen(Pruefung $p, string $xml, Eingangsweg $eingangsweg): int
    {
        $zwischen = tempnam(sys_get_temp_dir(), 'camt');
        if ($zwischen === false) {
            throw new \RuntimeException('Keine Zwischendatei möglich.');
        }
        try {
            file_put_contents($zwischen, $xml);
            $titel = 'Kontoauszug '.$p->geldkonto
                .($p->auszug->auszugsnummer === null ? '' : ' Nr. '.$p->auszug->auszugsnummer)
                .' '.Anzeige::datum($p->auszug->von)
                .($p->auszug->von === $p->auszug->bis ? '' : '–'.Anzeige::datum($p->auszug->bis));

            return $this->dokumente->ablegen($zwischen, $p->datei, $titel, $eingangsweg, now()->toDateString(), 'kontoauszug');
        } finally {
            @unlink($zwischen);
        }
    }
}

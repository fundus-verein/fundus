<?php

declare(strict_types=1);

namespace App\Schnittstellen;

use App\Antraege\Antraege;
use App\Antraege\Antragsstatus;
use App\Antraege\Auszahlungen;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Formulare\Anlagen;
use App\Formulare\Foerderantragsformular;
use App\Support\Iban;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Was die Förderideen-Plattform über die Schnittstelle schickt und abfragt (Fachkonzept 13.3, 13.7; 2.12.2026).
 *
 *   einreichen()   Ein bewilligter Antrag kommt an: Prüfen, Angaben und Anlagen als Dokumente ablegen, als
 *                  bestätigten Formulareingang in den Eingangskorb legen. Fachdaten entstehen erst bei der Übernahme
 *                  durch einen Menschen ({@see Beschlussuebernahme}).
 *   stand()        Was die Plattform über ihren Antrag wissen darf: Eingang, Übernahme, Zusage, Auszahlung,
 *                  Verwendungsnachweis. Nie IBAN, interne Notizen oder Namen von Vorstandsmitgliedern.
 *
 * Wiederholungen: Schickt die Plattform denselben Antrag noch einmal (gleiche Nummer, gleicher Inhalt), antwortet
 * Fundus wie beim ersten Mal und legt nichts doppelt an. Anderer Inhalt unter derselben Nummer wird abgewiesen
 * (409), solange der Eingang nicht abgelehnt ist; nach einer Ablehnung darf die Plattform berichtigt neu schicken.
 */
final class Foerderantragseingang
{
    public const string FASSUNG = 'Schnittstelle '.Foerderantragsformat::SCHEMA;

    /**
     * @param  array<string, mixed>  $daten  das JSON des Aufrufs
     * @param  list<UploadedFile>  $dateien  Anlagen
     * @return array{0: int, 1: array<string, mixed>} HTTP-Status und Antwort
     */
    public function einreichen(\stdClass $schnittstelle, array $daten, array $dateien): array
    {
        $fehler = Foerderantragsformat::fehler($daten);
        $anlagen = [];
        if ($fehler === []) {
            [$anlagen, $anlagenfehler] = self::anlagenPruefen($daten, $dateien);
            $fehler = $anlagenfehler === [] ? [] : ['anlagen' => $anlagenfehler];
        }
        if ($fehler !== []) {
            return [422, ['meldung' => 'Die Angaben sind unvollständig oder falsch.', 'fehler' => $fehler]];
        }

        $angaben = Foerderantragsformat::angaben($daten);
        $hash = self::inhaltHash($daten, $anlagen);

        return DB::transaction(function () use ($schnittstelle, $angaben, $hash, $anlagen): array {
            // Gleichzeitige Wiederholungen derselben Nummer: nur eine legt an
            DB::select("select pg_advisory_xact_lock(hashtext('schnittstelle_eingang'), hashtext(?))", [$schnittstelle->id.'/'.$angaben['externe_id']]);
            $vorhanden = DB::table('formulareingang')->where('schnittstelle_id', $schnittstelle->id)->where('externe_id', $angaben['externe_id'])
                ->where('status', '<>', 'abgelehnt')->first();
            if ($vorhanden instanceof \stdClass) {
                return $vorhanden->inhalt_hash === $hash
                    ? [200, $this->stand((int) $schnittstelle->id, $angaben['externe_id']) ?? []]
                    : [409, ['meldung' => "Unter der Nummer {$angaben['externe_id']} liegt schon ein anderer Antrag vor. Änderungen nach dem Eingang bitte mit dem Verein klären; "
                        .'lehnt der Verein den Eingang ab, kann er berichtigt neu geschickt werden.']];
            }

            $dokumente = app(Dokumente::class);
            $wer = $angaben['organisation'];
            $dokumentId = $this->angabenAblegen($dokumente, $schnittstelle, $angaben);
            $abgelegt = [];
            foreach ($anlagen as $anlage) {
                $abgelegt[] = $anlage + ['dokument_id' => $dokumente->ablegen($anlage['pfad'], $anlage['name'], 'Anlage zum Förderantrag: '.$anlage['name'],
                    Eingangsweg::Schnittstelle, now()->toDateString(), 'foerderantrag', quelle: Quelle::Schnittstelle)];
            }

            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Schnittstelle, "Bewilligter Förderantrag über „{$schnittstelle->bezeichnung}“: {$angaben['titel']} ({$wer})");
            $id = (int) DB::table('formulareingang')->insertGetId([
                'art' => Foerderantragsformular::ART,
                'email' => $angaben['email'],
                'formularfassung' => self::FASSUNG,
                'angaben' => json_encode(Iban::inAngabenVerschluesseln($angaben), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'eingegangen_am' => now(),
                'status' => 'bestaetigt',
                'bestaetigt_am' => now(),
                'dokument_id' => $dokumentId,
                'schnittstelle_id' => $schnittstelle->id,
                'externe_id' => $angaben['externe_id'],
                'inhalt_hash' => $hash,
            ]);
            foreach ($abgelegt as $anlage) {
                DB::table('formulareingang_anlage')->insert(['eingang_id' => $id, 'dokument_id' => $anlage['dokument_id'],
                    'dateiname' => $anlage['name'], 'mime' => $anlage['mime'], 'groesse' => $anlage['groesse']]);
            }

            return [201, $this->stand((int) $schnittstelle->id, $angaben['externe_id']) ?? []];
        });
    }

    /**
     * Stand eines Antrags für die Plattform, oder null, wenn die Nummer unbekannt ist.
     *
     * @return array<string, mixed>|null
     */
    public function stand(int $schnittstelleId, string $externeId): ?array
    {
        // Ein laufender oder übernommener Eingang geht vor einem abgelehnten
        $e = DB::table('formulareingang')->where('schnittstelle_id', $schnittstelleId)->where('externe_id', $externeId)
            ->orderByRaw("status = 'abgelehnt'")->orderByDesc('id')->first();
        if (! $e instanceof \stdClass) {
            return null;
        }
        $antwort = ['externe_id' => $externeId, 'eingang' => (int) $e->id, 'eingegangen_am' => now()->parse($e->eingegangen_am)->toIso8601String()];
        if ($e->status === 'abgelehnt') {
            return $antwort + ['stand' => 'abgewiesen', 'grund' => (string) $e->abgelehnt_grund];
        }
        if ($e->status !== 'uebernommen' || $e->antrag_id === null) {
            return $antwort + ['stand' => 'eingegangen'];
        }

        $antragId = (int) $e->antrag_id;
        $antrag = app(Antraege::class)->antrag($antragId);
        $auszahlungen = app(Auszahlungen::class);
        $bewilligt = $auszahlungen->bewilligt($antragId);
        $ausgezahlt = $auszahlungen->ausgezahlt($antragId);
        $status = app(Antraege::class)->status($antragId);
        $entscheidung = DB::table('antrag_entscheidung')->where('antrag_id', $antragId)->whereNotNull('betrag')->orderByDesc('id')->first();
        $zuletzt = DB::table('antrag_auszahlung')->where('antrag_id', $antragId)->where('freigabe_ergebnis', 'freigegeben')->max('ausgezahlt_am');
        $geaendert = DB::table('antrag_status')->where('antrag_id', $antragId)->max('zeitpunkt');

        return $antwort + [
            'stand' => self::standAus($status, $bewilligt, $ausgezahlt),
            'antragsnummer' => (string) $antrag->nummer,
            'bewilligt' => $bewilligt,
            'ausgezahlt' => $ausgezahlt,
            'zuletzt_ausgezahlt_am' => $zuletzt === null ? null : (string) $zuletzt,
            'verwendungsnachweis_bis' => $entscheidung?->frist_verwendungsnachweis === null ? null : (string) $entscheidung->frist_verwendungsnachweis,
            'geaendert_am' => $geaendert === null ? null : now()->parse($geaendert)->toIso8601String(),
        ];
    }

    private static function standAus(Antragsstatus $status, string $bewilligt, string $ausgezahlt): string
    {
        return match ($status) {
            Antragsstatus::Bewilligt, Antragsstatus::Teilbewilligt => 'uebernommen',
            Antragsstatus::ZusageVersandt => (float) $ausgezahlt > 0 ? 'teilweise_ausgezahlt' : 'zusage_versandt',
            Antragsstatus::Ausgezahlt => (float) $ausgezahlt < (float) $bewilligt ? 'teilweise_ausgezahlt' : 'ausgezahlt',
            Antragsstatus::NachweisOffen => 'verwendungsnachweis_offen',
            Antragsstatus::NachweisGeprueft => 'verwendungsnachweis_geprueft',
            Antragsstatus::Abgeschlossen => 'abgeschlossen',
            Antragsstatus::Zurueckgezogen => 'zurueckgezogen',
            default => $status->value,
        };
    }

    /**
     * Anlagen prüfen: Typ am Inhalt (nur PDF, JPEG, PNG), Größe, Anzahl, und die Prüfsummen, wenn die Plattform sie angibt.
     *
     * @param  array<string, mixed>  $daten
     * @param  list<UploadedFile>  $dateien
     * @return array{0: list<array{pfad: string, name: string, mime: string, groesse: int, sha256: string}>, 1: list<string>}
     */
    private static function anlagenPruefen(array $daten, array $dateien): array
    {
        if (count($dateien) > Anlagen::MAX_ANLAGEN) {
            return [[], ['Es sind höchstens '.Anlagen::MAX_ANLAGEN.' Anlagen möglich.']];
        }
        $anlagen = [];
        $fehler = [];
        $gesamt = 0;
        foreach ($dateien as $datei) {
            $name = Anlagen::dateiname((string) $datei->getClientOriginalName());
            if (! $datei->isValid()) {
                $fehler[] = "Die Datei „{$name}“ kam nicht vollständig an.";

                continue;
            }
            try {
                $geprueft = Anlagen::pruefen((string) $datei->getRealPath(), $name);
            } catch (\DomainException $e) {
                $fehler[] = $e->getMessage();

                continue;
            }
            $gesamt += $geprueft['groesse'];
            $anlagen[] = ['pfad' => (string) $datei->getRealPath(), 'name' => $name, 'sha256' => (string) hash_file('sha256', (string) $datei->getRealPath())] + $geprueft;
        }
        if ($gesamt > Anlagen::MAX_BYTE_GESAMT) {
            $fehler[] = 'Alle Anlagen zusammen dürfen höchstens '.intdiv(Anlagen::MAX_BYTE_GESAMT, 1024 * 1024).' MB groß sein.';
        }
        // Angekündigte Anlagen: Die Prüfsummen müssen genau zu den mitgeschickten Dateien passen
        if (is_array($daten['anlagen'] ?? null) && $fehler === []) {
            $erwartet = array_map(fn (array $a): string => (string) $a['sha256'], $daten['anlagen']);
            $erhalten = array_column($anlagen, 'sha256');
            sort($erwartet);
            sort($erhalten);
            if ($erwartet !== $erhalten) {
                $fehler[] = 'Die mitgeschickten Dateien passen nicht zu den angekündigten Anlagen (Anzahl oder SHA-256 weichen ab).';
            }
        }

        return [$fehler === [] ? $anlagen : [], $fehler];
    }

    /**
     * Prüfsumme über Inhalt und Anlagen, unabhängig von der Reihenfolge der Schlüssel im JSON.
     *
     * @param  array<string, mixed>  $daten
     * @param  list<array{sha256: string}>  $anlagen
     */
    private static function inhaltHash(array $daten, array $anlagen): string
    {
        $sortiert = function (mixed $wert) use (&$sortiert): mixed {
            if (! is_array($wert)) {
                return $wert;
            }
            if (! array_is_list($wert)) {
                ksort($wert);
            }

            return array_map($sortiert, $wert);
        };
        unset($daten['anlagen']);
        $dateien = array_column($anlagen, 'sha256');
        sort($dateien);

        return hash('sha256', json_encode([$sortiert($daten), $dateien], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * Die Angaben als unveränderliches XML-Dokument (wie bei den Formularen, 11.6), die IBAN nur gekürzt: Wer Anträge
     * sieht, soll nicht automatisch Bankdaten sehen. Die volle IBAN steht verschlüsselt in den Angaben des Eingangs.
     *
     * @param  array<string, string>  $angaben
     */
    private function angabenAblegen(Dokumente $dokumente, \stdClass $schnittstelle, array $angaben): int
    {
        if (isset($angaben['iban'])) {
            $angaben['iban'] = Iban::gekuerzt($angaben['iban']);
        }
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $wurzel = $dom->appendChild($dom->createElement('formulareingang'));
        foreach (['art' => Foerderantragsformular::ART, 'formularfassung' => self::FASSUNG, 'schnittstelle' => (string) $schnittstelle->bezeichnung,
            'eingegangen_am' => now()->toIso8601String()] as $name => $wert) {
            $wurzel->appendChild($dom->createElement($name))->appendChild($dom->createTextNode($wert));
        }
        $knoten = $wurzel->appendChild($dom->createElement('angaben'));
        foreach ($angaben as $feld => $wert) {
            $knoten->appendChild($dom->createElement($feld))->appendChild($dom->createTextNode($wert));
        }

        $datei = tempnam(sys_get_temp_dir(), 'schnittstelle');
        if ($datei === false) {
            throw new \RuntimeException('Keine Zwischendatei möglich.');
        }
        try {
            file_put_contents($datei, (string) $dom->saveXML());

            return $dokumente->ablegen($datei, 'Förderantrag '.$angaben['externe_id'].'.xml', 'Bewilligter Förderantrag ('.$schnittstelle->bezeichnung.'): '
                .$angaben['titel'].' ('.$angaben['organisation'].')', Eingangsweg::Schnittstelle, now()->toDateString(), 'foerderantrag', quelle: Quelle::Schnittstelle);
        } finally {
            @unlink($datei);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Altdaten\Einstellungen;
use App\Altdaten\Exportleser;
use App\Altdaten\Meldung;
use App\Altdaten\Pruefbericht;
use App\Altdaten\Uebernahme;
use App\Betrieb\Importordner;
use App\Kassenbuch\Nacherfassung;
use App\Kassenbuch\Tabellenformat\Einlesepruefung;
use App\Kassenbuch\Tabellenformat\KassenbuchTabelleLesen;
use App\Kassenbuch\Tabellenformat\TabelleUngueltig;
use App\Kassenbuch\Tabellenformat\Zuordnungen;
use App\Support\Protokoll\Kontext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Altdaten aus FIRMA&VEREIN übernehmen (Fachkonzept 6.5): zuerst Probelauf, dann Echtlauf.
 *
 *     php artisan fundus:import firmaverein export.xlsx --letzter-lauf=2025-12-01
 *     php artisan fundus:import firmaverein export.xlsx --letzter-lauf=2025-12-01 --bericht=pruefliste.csv --ersteller=kasse@example.org
 *     php artisan fundus:import firmaverein export.xlsx --letzter-lauf=2025-12-01 --teilbar=pruefprotokoll-teilbar.md
 *     php artisan fundus:import firmaverein export.xlsx --letzter-lauf=2025-12-01 --uebernehmen
 *
 * Der Probelauf läuft wirklich durch die Datenbank und rollt am Ende alles zurück; der Prüfbericht ist
 * deshalb genau das, was der Echtlauf täte. Erst --uebernehmen schreibt. Neben der Prüfliste mit echten Werten
 * entsteht eine teilbare Fassung ohne personenbezogene Daten (Fachkonzept 6.5, Schritt 2).
 *
 * Kassenbuch-Tabelle 2027 einlesen und prüfen (Probelauf, Fachkonzept 10.8 und 18.3):
 *
 * Kassenbuch-Tabelle einlesen und prüfen (Probelauf, Fachkonzept 10.8 und 18.3):
 *
 *     php artisan fundus:import kassenbuch kassenbuch-2027.xlsx
 *     php artisan fundus:import kassenbuch kassenbuch-2027.xlsx --zuordnen="kategorie:Porto=Verwaltungskosten"
 *
 *     php artisan fundus:import kassenbuch kassenbuch-2027.xlsx --buchen
 *
 * Zeigt das Prüfprotokoll und was die Nacherfassung buchen würde (Probelauf). Mit --zuordnen wird
 * eine Zuordnung alt → neu gespeichert und gilt dann für diese und alle späteren Dateien. Erst
 * --buchen bucht (App\Kassenbuch\Nacherfassung); schon nacherfasste Belege werden übersprungen.
 */
#[Signature('fundus:import {was : was eingelesen wird (kassenbuch oder firmaverein)} {datei : XLSX- oder ODS-Datei (Name im Ordner import oder voller Pfad)} {--zuordnen=* : Zuordnung alt → neu als art:alter Wert=neuer Wert; art ist geldkonto, kategorie, sphaere oder aufteilungsschluessel} {--buchen : bereite Belege wirklich buchen (Nacherfassung), sonst nur Probelauf} {--uebernehmen : firmaverein: wirklich übernehmen, sonst nur Probelauf (alles wird zurückgerollt)} {--letzter-lauf= : firmaverein: Datum des letzten Lastschriftlaufs im Altsystem (JJJJ-MM-TT)} {--beitrag-ab=2027-01-01 : firmaverein: ab wann die Beitragsvereinbarungen gelten (Start des neuen Kassenbuchs)} {--stichtag= : firmaverein: Importtag (Vorgabe: heute)} {--art-person=Mitglied : firmaverein: Mitgliedsart für Personen} {--art-organisation=Mitglied : firmaverein: Mitgliedsart für Organisationen} {--beitragsart=Mitgliedsbeitrag : firmaverein: Beitragsart der Vereinbarungen} {--austritt-folgetag : firmaverein: „Austritt“ ist der erste Tag ohne Mitgliedschaft (Vorgabe: der letzte Tag der Mitgliedschaft)} {--zahlmerkmal=* : firmaverein: alter Wert=lastschrift|ueberweisung|bar|befreit} {--bericht= : firmaverein: Prüfliste als CSV-Datei speichern (dazu die teilbare Fassung als …-teilbar.md)} {--teilbar= : firmaverein: teilbare, anonymisierte Fassung als Markdown-Datei speichern} {--ersteller= : firmaverein: E-Mail des Benutzerkontos, das die Mitteilungen an Mitglieder im Ausgang erstellt (ohne: keine Mitteilungen)}')]
#[Description('Kassenbuch-Tabelle einlesen und nacherfassen oder Altdaten aus FIRMA&VEREIN übernehmen (ohne --buchen/--uebernehmen nur Probelauf)')]
final class Import extends Command
{
    public function handle(KassenbuchTabelleLesen $lesen, Einlesepruefung $pruefung, Zuordnungen $zuordnungen, Nacherfassung $nacherfassung): int
    {
        if ($this->argument('was') === 'firmaverein') {
            return $this->firmaverein();
        }
        if ($this->argument('was') !== 'kassenbuch') {
            $this->error('Bisher gibt es nur: kassenbuch, firmaverein');

            return self::FAILURE;
        }

        try {
            /** @var string $datei */
            $datei = Importordner::standard()->eingabe((string) $this->argument('datei'));
            $tabelle = $lesen->lesen($datei);

            /** @var list<string> $angaben */
            $angaben = $this->option('zuordnen');
            foreach ($angaben as $angabe) {
                if (preg_match('/^([a-z]+):(.+?)=(.+)$/u', $angabe, $t) !== 1) {
                    $this->error("--zuordnen=\"{$angabe}\": bitte als art:alter Wert=neuer Wert angeben.");

                    return self::FAILURE;
                }
                $zuordnungen->festlegen($t[1], trim($t[2]), trim($t[3]), $this->stichtag($tabelle->geschaeftsjahr, $t[1], trim($t[3])));
                $this->line("Zuordnung gespeichert: {$t[1]} „".trim($t[2]).'“ → „'.trim($t[3]).'“');
            }

            $protokoll = $pruefung->pruefen($tabelle);
        } catch (TabelleUngueltig|\DomainException|\InvalidArgumentException $fehler) {
            $this->error($fehler->getMessage());

            return self::FAILURE;
        }

        $anzahl = $protokoll->anzahl();
        $this->info("Prüfprotokoll Kassenbuch {$protokoll->geschaeftsjahr} (Formatversion {$tabelle->formatversion})");
        $this->line("Zeilen: {$anzahl['bereit']} bereit, {$anzahl['klaerung']} zur Klärung, {$anzahl['fehler']} fehlerhaft");

        foreach ($protokoll->unbekannt as $art => $werte) {
            $this->newLine();
            $this->warn("Unbekannte Werte ({$art}), bitte zuordnen:");
            foreach ($werte as $wert) {
                $this->line("  „{$wert}“   z. B. --zuordnen=\"{$art}:{$wert}=…\"");
            }
        }

        $offen = array_filter($protokoll->zeilen, fn (array $z): bool => $z['status'] !== 'bereit');
        if ($offen !== []) {
            $this->newLine();
            $this->table(['Zeile', 'Status', 'Meldungen'], array_map(fn (array $z): array => [
                $z['zeile'], $z['status'] === 'fehler' ? 'Fehler' : 'Klärung', implode('; ', $z['meldungen']),
            ], $offen));
        }

        $this->newLine();
        $this->table(['Geldkonto', 'Summe laut Tabelle'], array_map(null, array_keys($protokoll->summeJeGeldkonto), array_values($protokoll->summeJeGeldkonto)));
        $namen = DB::table('sphaere')->pluck('bezeichnung', 'schluessel')->all();
        $this->table(['Sphäre', 'Summe (bereite Zeilen)'], array_map(fn (string $s, string $summe): array => [$namen[$s] ?? $s, $summe], array_keys($protokoll->summeJeSphaere), array_values($protokoll->summeJeSphaere)));

        if ($protokoll->fehlendeBelegnummern !== []) {
            $this->warn('Fehlende Belegnummern (Lücken): '.implode(', ', $protokoll->fehlendeBelegnummern));
        }

        try {
            $buchen = (bool) $this->option('buchen');
            $ergebnis = $buchen ? $nacherfassung->buchen($protokoll, basename($datei)) : $nacherfassung->probelauf($protokoll, basename($datei));
        } catch (\DomainException $fehler) {
            $this->error($fehler->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->info($buchen ? 'Nacherfassung' : 'Nacherfassung (Probelauf, nichts gebucht)');
        $this->line(($buchen ? 'Gebucht: ' : 'Würde gebucht: ').$ergebnis->gebucht.' Belege; schon nacherfasst: '.count($ergebnis->schonNacherfasst)
            .'; zur Klärung: '.count($ergebnis->klaerung).'; Kontoumsätze aus Auszügen ohne Buchung: '.$ergebnis->offeneUmsaetze);
        if ($ergebnis->klaerung !== []) {
            $this->table(['Beleg', 'Zeilen', 'Klärung'], array_map(fn (array $k): array => [
                $k['beleg'], implode(', ', $k['zeilen']), $k['meldung'],
            ], $ergebnis->klaerung));
        }
        if (! $buchen && $ergebnis->gebucht > 0) {
            $this->line('Zum Buchen denselben Befehl mit --buchen ausführen.');
        }

        return self::SUCCESS;
    }

    /** Altdaten aus FIRMA&VEREIN: Probelauf oder Echtlauf mit Prüfbericht. */
    private function firmaverein(): int
    {
        $datei = Importordner::standard()->eingabe((string) $this->argument('datei'));
        $echt = (bool) $this->option('uebernehmen');

        $stichtag = (string) ($this->option('stichtag') ?: now()->toDateString());
        $letzter = $this->option('letzter-lauf') ? (string) $this->option('letzter-lauf') : null;
        foreach (['stichtag' => $stichtag, 'beitrag-ab' => (string) $this->option('beitrag-ab'), 'letzter-lauf' => $letzter] as $name => $wert) {
            if ($wert !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $wert) !== 1) {
                $this->error("--{$name}: bitte als JJJJ-MM-TT angeben (z. B. 2025-12-01).");

                return self::FAILURE;
            }
        }

        // Mitteilungen an Mitglieder (Dubletten, ergänzte Mandate) brauchen ein Konto als Ersteller im Ausgang
        $ersteller = null;
        if (filled($this->option('ersteller'))) {
            $ersteller = DB::table('users')->where('email', (string) $this->option('ersteller'))->value('id');
            if ($ersteller === null) {
                $this->error('--ersteller: Es gibt kein Benutzerkonto mit der E-Mail „'.$this->option('ersteller').'“.');

                return self::FAILURE;
            }
            $ersteller = (int) $ersteller;
        }

        $zahlmerkmale = [];
        /** @var list<string> $angaben */
        $angaben = $this->option('zahlmerkmal');
        foreach ($angaben as $angabe) {
            if (preg_match('/^(.+)=(lastschrift|ueberweisung|bar|befreit)$/u', $angabe, $t) !== 1) {
                $this->error("--zahlmerkmal=\"{$angabe}\": bitte als alter Wert=lastschrift|ueberweisung|bar|befreit angeben.");

                return self::FAILURE;
            }
            $zahlmerkmale[trim($t[1])] = $t[2];
        }

        // Nie stumm bleiben: Bei einem harten Abbruch (Speicherlimit, Fatal) steht die Ursache sonst nur im Log
        $this->line("Lese {$datei} …");
        register_shutdown_function(function (): void {
            $fehler = error_get_last();
            if ($fehler !== null && in_array($fehler['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE], true)) {
                fwrite(STDERR, "\nDer Import wurde hart abgebrochen: {$fehler['message']} ({$fehler['file']}:{$fehler['line']})\n"
                    .'Speicherlimit: '.ini_get('memory_limit').', höchster Verbrauch: '.round(memory_get_peak_usage(true) / 1048576).' MB. Mit „php -d memory_limit=1G artisan …“ nochmal versuchen.'."\n");
            }
        });

        try {
            $export = app(Exportleser::class)->lesen($datei);
            $uebernahme = app(Uebernahme::class);
            // Der Ersteller steht auch im Änderungsprotokoll als Benutzer (Backlog 3, Teil A); ohne --ersteller bleibt es „System“
            Kontext::benutzer($ersteller);
            // Ein langer Lauf zeigt, dass er arbeitet: alle 50 Zeilen eine Zeile
            $uebernahme->fortschritt = function (string $schritt, int $nr, int $gesamt): void {
                if ($nr === 1 || $nr % 50 === 0 || $nr === $gesamt) {
                    $this->line("  {$schritt}: {$nr} von {$gesamt}");
                }
            };
            $bericht = $uebernahme->ausfuehren($export, new Einstellungen(
                dateiname: basename($datei),
                stichtag: $stichtag,
                beitragAb: (string) $this->option('beitrag-ab'),
                letzterLauf: $letzter,
                austrittIstLetzterTag: ! $this->option('austritt-folgetag'),
                artPerson: (string) $this->option('art-person'),
                artOrganisation: (string) $this->option('art-organisation'),
                beitragsart: (string) $this->option('beitragsart'),
                zahlmerkmale: $zahlmerkmale,
                ersteller: $ersteller,
            ), $echt);
        } catch (\RuntimeException|\DomainException $fehler) {
            $this->error($fehler->getMessage());

            return self::FAILURE;
        } catch (\Throwable $fehler) {
            $this->error(get_class($fehler).': '.$fehler->getMessage().' ('.basename($fehler->getFile()).':'.$fehler->getLine().')');

            return self::FAILURE;
        } finally {
            // In der Konsole (und in Tests) darf der Ersteller nicht für spätere Schreibvorgänge hängen bleiben
            Kontext::benutzer(null);
        }

        $this->berichtZeigen($bericht);

        if ($this->option('bericht')) {
            $ziel = $this->speichern((string) $this->option('bericht'), $bericht->alsCsv());
            $this->line('Prüfliste gespeichert (mit echten Daten, nicht weitergeben): '.$ziel);
        }
        $teilbar = $this->option('teilbar') ? (string) $this->option('teilbar')
            : ($this->option('bericht') ? preg_replace('/(\.[^.\/]*)?$/', '-teilbar.md', (string) $this->option('bericht'), 1) : null);
        if ($teilbar !== null) {
            $ziel = $this->speichern((string) $teilbar, $bericht->teilbar());
            $this->line('Teilbare Fassung gespeichert (anonymisiert, darf weitergegeben werden): '.$ziel);
        } else {
            $this->line('Eine anonymisierte, teilbare Fassung des Protokolls speichert --teilbar=pruefprotokoll-teilbar.md.');
        }
        $this->line('Höchster Speicherverbrauch: '.round(memory_get_peak_usage(true) / 1048576).' MB von '.ini_get('memory_limit').'.');
        if (! $echt) {
            $this->newLine();
            $this->info('Probelauf: nichts wurde gespeichert. Zum Übernehmen denselben Befehl mit --uebernehmen ausführen.');
        } else {
            // Sicherheitsprüfung 19.11.2026, M5: Exportdatei und Prüflisten enthalten echte Mitgliederdaten
            $this->newLine();
            $this->warn('Exportdatei, Prüfliste und Protokoll enthalten personenbezogene Daten (auch IBANs). Nach der Kontrolle im Serverordner löschen:');
            $this->line('  shred -u import/* 2>/dev/null || rm -f import/*');
            $this->line('Liegen Dateien ersatzweise im Container (storage/app), dort ebenso: docker compose exec app sh -c \'rm -f storage/app/pruef*\'');
        }

        return self::SUCCESS;
    }

    /** In den Ordner import schreiben, bei rootless Docker ersatzweise nach storage/app. */
    private function speichern(string $name, string $inhalt): string
    {
        $ordner = Importordner::standard();
        $ziel = $ordner->ausgabe($name);
        if (@file_put_contents($ziel, $inhalt) === false) {
            // Rootless Docker: der Container-Benutzer darf in den eingebundenen Ordner nicht schreiben
            $ziel = $ordner->ausweichAusgabe($ziel);
            file_put_contents($ziel, $inhalt);
            $this->warn("In den Ordner import darf der Container nicht schreiben; die Datei liegt stattdessen unter {$ziel}. Holen mit: docker compose cp app:{$ziel} .");
        }
        // Prüfliste und Protokoll enthalten Namen und Anschriften: nur für den Eigentümer lesbar (M5)
        @chmod($ziel, 0600);

        return $ziel;
    }

    private function berichtZeigen(Pruefbericht $bericht): void
    {
        $this->info(($bericht->echt ? 'Übernahme' : 'Probelauf Übernahme').' aus '.$bericht->datei);
        foreach ($bericht->allgemein as $zeile) {
            $this->line('  '.$zeile);
        }

        $this->newLine();
        $this->table(['Ergebnis', 'Anzahl'], $bericht->ergebnis());

        $this->line('Abgleich mit dem Altsystem:');
        $this->table(['', 'laut Datei', 'in Fundus'], $bericht->abgleich());
        if ($bericht->abgleichErklaerung() !== '') {
            $this->line($bericht->abgleichErklaerung());
        }
        $this->line("Mandate mit Folgelastschrift: {$bericht->folgelastschriften}; als Erstlastschrift (FRST) laufen: ".count($bericht->erstlastschriften));
        if ($bericht->naechsteMitgliedsnummer !== null) {
            $this->line("Die nächste neue Mitgliedsnummer ist {$bericht->naechsteMitgliedsnummer}.");
        }
        if ($bericht->austrittstage !== []) {
            arsort($bericht->austrittstage);
            $this->line('Austrittsdaten (Tag.Monat → Anzahl), zur Gegenprobe der Annahme: '.implode(', ', array_map(fn (string $t, int $n): string => "{$t} → {$n}", array_keys($bericht->austrittstage), array_values($bericht->austrittstage))));
        }
        if ($bericht->anonymNachJahr !== []) {
            ksort($bericht->anonymNachJahr);
            $this->line('Anonym übernommene Ehemalige nach Austrittsjahr: '.implode(', ', array_map(fn (string $j, int $n): string => "{$j} → {$n}", array_keys($bericht->anonymNachJahr), array_values($bericht->anonymNachJahr))));
        }

        $gruende = $bericht->jeGrund();
        foreach ([Meldung::FEHLER => 'Fehler (Zeile nicht oder nur teilweise übernommen)', Meldung::KLAERUNG => 'Prüfliste (übernommen, bitte ansehen)', Meldung::HINWEIS => 'Hinweise'] as $stufe => $titel) {
            if (isset($gruende[$stufe])) {
                $this->newLine();
                $this->warn($titel);
                $this->table(['Grund', 'Zeilen'], array_map(fn (string $c, int $n): array => [$c, $n], array_keys($gruende[$stufe]), array_values($gruende[$stufe])));
            }
        }

        $zeilen = [];
        foreach ($bericht->zeilen as $z) {
            foreach ($z['meldungen'] as $m) {
                if ($m->stufe !== Meldung::HINWEIS) {
                    $zeilen[] = [$z['zeile'], $z['nummer'], $z['name'], $m->stufe === Meldung::FEHLER ? 'Fehler' : 'Klärung', $m->text];
                }
            }
        }
        if ($zeilen !== []) {
            $this->newLine();
            $this->table(['Zeile', 'PersNr', 'Name', 'Stufe', 'Meldung'], array_slice($zeilen, 0, 200));
            if (count($zeilen) > 200) {
                $this->line('… und '.(count($zeilen) - 200).' weitere. Alle Meldungen stehen in der Datei, die --bericht=… schreibt.');
            }
        }
        if ($bericht->erstlastschriften !== [] && count($bericht->erstlastschriften) <= 60) {
            $this->newLine();
            $this->line('Mandate, die als Erstlastschrift (FRST) laufen:');
            $this->table(['Zeile', 'PersNr', 'Name', 'Mandatsreferenz'], array_map(fn (array $e): array => array_values($e), $bericht->erstlastschriften));
        }
    }

    /** Ein Tag im Geschäftsjahr, an dem das Ziel der Zuordnung gilt (Anfang, sonst Ende). */
    private function stichtag(string $geschaeftsjahr, string $art, string $ziel): string
    {
        $jahr = DB::selectOne('select lower(zeitraum)::text as beginn, (upper(zeitraum) - 1)::text as ende from geschaeftsjahr where bezeichnung = ?', [$geschaeftsjahr]);
        if ($jahr === null) {
            throw new TabelleUngueltig("Geschäftsjahr „{$geschaeftsjahr}“ ist in Fundus nicht angelegt.");
        }
        $tabelle = match ($art) {
            'geldkonto' => 'geldkonto_zustand',
            'kategorie' => 'buchungskategorie_zustand',
            'aufteilungsschluessel' => 'aufteilungsschluessel_zustand',
            default => null,
        };
        if ($tabelle !== null && DB::selectOne("select 1 as x from {$tabelle} where bezeichnung = ? and gueltig @> ?::date", [$ziel, $jahr->beginn]) === null) {
            return $jahr->ende;
        }

        return $jahr->beginn;
    }
}

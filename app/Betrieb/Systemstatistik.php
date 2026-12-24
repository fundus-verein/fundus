<?php

declare(strict_types=1);

namespace App\Betrieb;

use App\Berichte\Bericht;
use App\Berichte\Tabelle;
use App\Partner\Darstellung;
use App\Support\Version;
use Illuminate\Support\Facades\DB;

/**
 * Systemstatistik (24.11.2026): wie viel Fundus verwaltet und wie viel Platz es braucht. Nur Anzahlen und
 * Größen, keine Inhalte und keine Personen, darum auch für Betrieb und Prüfung unbedenklich (Fachkonzept 17, 18).
 *
 *   - Dokumente nach Dateityp und Dokumentklasse, mit Seiten und Größe (Summe der Versionen laut Datenbank),
 *   - E-Mails: Eingang aus dem Vereinspostfach, Ausgang je Kanal mit Zustellung, letzte Abrufe,
 *   - Speicherplatz: Datenbank, größte Tabellen, Dateiablage und freier Platz auf dem Datenträger,
 *   - Mengen: Partner, Mitgliedschaften, Buchungen, Kontoumsätze, Einträge im Änderungsprotokoll,
 *   - Betrieb: Warteschlange, gescheiterte Aufträge, Fundus-Stand, PHP und PostgreSQL (den Migrationsstand darf die
 *     Anwendung nicht lesen, er steht im Reiter Sicherung).
 *
 * Gerechnet wird beim Öffnen der Seite; bei ~1.000 Mitgliedern sind das wenige Zählabfragen.
 */
final class Systemstatistik
{
    /** Zeitraum für „zuletzt“: die letzten 30 Tage */
    private const int TAGE = 30;

    public function bericht(string $heute): Bericht
    {
        return new Bericht('system', 'Systemstatistik', Darstellung::datum($heute), [
            $this->dokumente(),
            $this->dokumentklassen(),
            $this->mails(),
            $this->speicher(),
            $this->tabellen(),
            $this->mengen(),
            $this->betrieb(),
        ]);
    }

    private function dokumente(): Tabelle
    {
        // Dateityp der aktuellen Version je Dokument; Größe und Seiten über alle Versionen (so viel liegt in der Ablage)
        $zeilen = DB::select(
            "select case
                      when v.mime = 'application/pdf' then 'PDF'
                      when v.mime like 'image/%' then 'Bild (JPEG, PNG, TIFF)'
                      when v.mime = 'message/rfc822' then 'E-Mail (.eml)'
                      when v.mime like '%xml%' then 'XML (Kontoauszug, E-Rechnung)'
                      else 'Sonstige'
                    end as art,
                    count(distinct v.dokument_id) as dokumente, count(*) as versionen,
                    coalesce(sum(v.seitenzahl), 0) as seiten, coalesce(sum(v.groesse), 0) as groesse
               from dokument_version v
              group by 1 order by 3 desc",
        );
        $daten = array_map(fn (\stdClass $z): array => [(string) $z->art, (int) $z->dokumente, (int) $z->versionen, (int) $z->seiten, self::mb((int) $z->groesse)], $zeilen);
        $daten[] = ['Gesamt', array_sum(array_column($daten, 1)), array_sum(array_column($daten, 2)), array_sum(array_column($daten, 3)), round(array_sum(array_column($daten, 4)), 1)];

        return new Tabelle('Dokumente nach Dateityp', [['Dateityp', Tabelle::TEXT], ['Dokumente', Tabelle::ANZAHL], ['Versionen', Tabelle::ANZAHL],
            ['Seiten', Tabelle::ANZAHL], ['MB', Tabelle::DEZIMAL]], $daten, [count($daten) - 1],
            'Ein Dokument mit mehreren Dateitypen (nach einer neuen Version) zählt bei jedem Typ. Seiten nur, soweit gezählt.');
    }

    private function dokumentklassen(): Tabelle
    {
        $zeilen = DB::select(
            "select coalesce(k.bezeichnung, d.dokumentklasse, 'noch nicht eingeordnet') as klasse, count(*) as anzahl,
                    count(*) filter (where d.angelegt_am >= now() - make_interval(days => ?)) as neu
               from dokument d
               left join dokumentklasse k on k.schluessel = d.dokumentklasse
              group by 1 order by 2 desc",
            [self::TAGE],
        );
        $daten = array_map(fn (\stdClass $z): array => [(string) $z->klasse, (int) $z->anzahl, (int) $z->neu], $zeilen);
        $daten[] = ['Gesamt', array_sum(array_column($daten, 1)), array_sum(array_column($daten, 2))];

        return new Tabelle('Dokumente nach Dokumentklasse', [['Dokumentklasse', Tabelle::TEXT], ['Dokumente', Tabelle::ANZAHL],
            ['neu in '.self::TAGE.' Tagen', Tabelle::ANZAHL]], $daten, [count($daten) - 1]);
    }

    private function mails(): Tabelle
    {
        $tage = self::TAGE;
        $ein = DB::selectOne(
            "select count(*) as alle, count(*) filter (where empfangen_am >= now() - make_interval(days => ?)) as neu,
                    count(*) filter (where art = 'zustellfehler') as rueck
               from eingangsmail",
            [$tage],
        );
        $aus = DB::select(
            "select n.kanal, count(*) as alle,
                    count(*) filter (where n.erzeugt_am >= now() - make_interval(days => ?)) as neu,
                    count(*) filter (where exists (select from nachricht_zustellung z where z.nachricht_id = n.id and z.ereignis = 'versendet')) as versendet,
                    count(*) filter (where exists (select from nachricht_zustellung z where z.nachricht_id = n.id and z.ereignis in ('fehlgeschlagen', 'unzustellbar'))) as fehler
               from nachricht n group by 1 order by 1 desc",
            [$tage],
        );
        $daten = [['E-Mails aus dem Vereinspostfach', (int) $ein->alle, (int) $ein->neu, null, (int) $ein->rueck]];
        foreach ($aus as $a) {
            $daten[] = [$a->kanal === 'email' ? 'E-Mails von Fundus' : 'Briefe von Fundus', (int) $a->alle, (int) $a->neu, (int) $a->versendet, (int) $a->fehler];
        }
        $lauf = DB::selectOne('select beendet_am, fehler from postfach_lauf order by id desc limit 1');
        $fehlerLaeufe = (int) DB::scalar('select count(*) from postfach_lauf where fehler is not null and beendet_am >= now() - make_interval(days => ?)', [$tage]);

        return new Tabelle('E-Mails und Briefe', [['', Tabelle::TEXT], ['gesamt', Tabelle::ANZAHL], ['in '.$tage.' Tagen', Tabelle::ANZAHL],
            ['versendet', Tabelle::ANZAHL], ['Rückläufer/Fehler', Tabelle::ANZAHL]], $daten, [],
            $lauf === null ? 'Das Vereinspostfach wurde noch nicht abgerufen.'
                : 'Letzter Abruf '.Darstellung::datum(substr((string) $lauf->beendet_am, 0, 10)).' '.substr((string) $lauf->beendet_am, 11, 5)
                    .($lauf->fehler === null ? ' ohne Fehler' : ' mit Fehler').'; fehlgeschlagene Abrufe in '.$tage.' Tagen: '.$fehlerLaeufe.'.');
    }

    private function speicher(): Tabelle
    {
        $datenbank = (int) DB::scalar('select pg_database_size(current_database())');
        $dateien = (int) DB::scalar('select coalesce(sum(groesse), 0) from dokument_version');
        $pfad = storage_path('app');
        $frei = @disk_free_space($pfad);
        $gesamt = @disk_total_space($pfad);
        $daten = [
            ['Datenbank (PostgreSQL)', self::mb($datenbank)],
            ['Dokumente in der Ablage (laut Datenbank)', self::mb($dateien)],
        ];
        if (is_float($frei) && is_float($gesamt) && $gesamt > 0) {
            $daten[] = ['Datenträger der Ablage: frei', self::mb((int) $frei)];
            $daten[] = ['Datenträger der Ablage: gesamt', self::mb((int) $gesamt)];
        }

        return new Tabelle('Speicherplatz', [['', Tabelle::TEXT], ['MB', Tabelle::DEZIMAL]], $daten, [],
            'Freier Platz des Datenträgers, auf dem storage/app liegt (im Container das Volume). Sicherungen liegen woanders.');
    }

    private function tabellen(): Tabelle
    {
        $zeilen = DB::select(
            'select c.relname as tabelle, pg_total_relation_size(c.oid) as groesse, c.reltuples::bigint as zeilen
               from pg_class c join pg_namespace n on n.oid = c.relnamespace
              where n.nspname = current_schema() and c.relkind = \'r\'
              order by 2 desc limit 8',
        );

        return new Tabelle('Größte Tabellen', [['Tabelle', Tabelle::TEXT], ['Zeilen (geschätzt)', Tabelle::ANZAHL], ['MB', Tabelle::DEZIMAL]],
            array_map(fn (\stdClass $z): array => [(string) $z->tabelle, max(0, (int) $z->zeilen), self::mb((int) $z->groesse)], $zeilen), [],
            'Mit Indizes. Die Zeilenzahl schätzt PostgreSQL nach dem letzten ANALYZE.');
    }

    private function mengen(): Tabelle
    {
        $zaehlen = fn (string $sql): int => (int) DB::scalar($sql);
        $daten = [
            ['Partner (Personen und Organisationen)', $zaehlen('select count(*) from partner')],
            ['Aktive Mitgliedschaften heute', $zaehlen("select count(*) from mitgliedschaft_am(current_date) where status = 'aktiv'")],
            ['Buchungen', $zaehlen('select count(*) from buchung')],
            ['Kontoumsätze', $zaehlen('select count(*) from kontoumsatz')],
            ['Einträge im Änderungsprotokoll', $zaehlen('select count(*) from aenderungsprotokoll')],
            ['Benutzerkonten', $zaehlen('select count(*) from users')],
        ];

        return new Tabelle('Datenbestand', [['', Tabelle::TEXT], ['Anzahl', Tabelle::ANZAHL]], $daten);
    }

    private function betrieb(): Tabelle
    {
        $daten = [
            ['Aufträge in der Warteschlange', (string) DB::table('jobs')->count()],
            ['Gescheiterte Aufträge', (string) DB::table('failed_jobs')->count()],
            ['Fundus', trim((Version::release() ?? '').' '.(Version::commitKurz() ?? '')) ?: 'unbekannt'],
            ['PHP', PHP_VERSION],
            ['PostgreSQL', (string) DB::scalar("select current_setting('server_version')")],
        ];

        return new Tabelle('Betrieb', [['', Tabelle::TEXT], ['', Tabelle::TEXT]], $daten);
    }

    /** Bytes in MB mit einer Nachkommastelle */
    private static function mb(int $bytes): float
    {
        return round($bytes / 1048576, 1);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Datenbank;

use App\Support\Datenbank\Fremdschluesselindizes;
use App\Support\Datenbank\Rechte;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Regeln, die für JEDE Tabelle im Schema gelten, statt sie in jedem Feature-Test für „seine“ Tabellen zu prüfen.
 * Eine neue Migration ohne Protokoll::fuehren oder Rechte::… fällt hier sofort auf (E-05, E-23, GoBD).
 */
final class SchemaInvariantenTest extends TestCase
{
    /** Betriebsprotokolle und Laravel-Technik ohne Fachdaten: bewusst ohne Änderungsprotokoll (Begründung je Migration) */
    private const array OHNE_AENDERUNGSPROTOKOLL = [
        'aenderungsprotokoll',   // das Protokoll selbst
        'anmeldeprotokoll',      // Betriebsprotokoll der Anmeldungen, nur anfügbar
        'zugriffsprotokoll',     // Ansicht und Export sensibler Daten, nur anfügbar (18.1)
        'sicherung_lauf',        // Betriebsprotokoll von sichern.sh, nur anfügbar
        'postfach_lauf',         // Betriebsprotokoll des Postfachabrufs, alle fünf Minuten, nach Frist gelöscht (Migration protokoll_entlasten)
        // Schützt sich selbst, Entscheidung mit wer/wann in der Zeile, Übernahme als Korrektur der Anschrift (Migration protokoll_entlasten)
        'adressabgleich_ergebnis',
        // Externe Ablage: Betriebstabellen mit Dateipfaden, in denen Namen stehen können (Migration ablage)
        'ablage_datei', 'ablage_loeschung', 'ablage_lauf', 'dokument_pdfschutz', 'import_datei', 'vereinsexport',
        // Ergebnis der Freigabeprüfung wie ablage_lauf, ohne Fachdaten (Migration ablage_pruefung)
        'ablage_pruefung',
        // Systemmails im Verlauf: Inhalt mit Namen geht mit der Anonymisierung, soll nicht im Protokoll bleiben (Migration anlass_nachrichten_teil_b)
        'systemmail',
        // Nur eine Zahl je Jahr, ohne Personenbezug; im Protokoll stünde der Zeitpunkt jedes Aufrufs (Migration umstellcode_aufruf)
        'umstellcode_aufruf',
        // Arbeitsstand der KI-Aufträge wie die Warteschlange, keine Fachdaten (Migration ki_auftrag)
        'ki_auftrag',
        // Zwischenstand des Bildmodells je Schriftstück, 90 Tage (E-43, Migration ki_lesung)
        'ki_lesung',
        // Gehashte Wortzähler je Seite, Lernmaterial der lernenden Erkennung, kein lesbarer Text (Migration eingang_fortschritt_und_lernen)
        'stapelanalyse_merkmal',
        // Arbeitsstand der Hintergrund-Erkennung je Dokumentversion, Ergebnis steht in stapelanalyse und ki_vorschlag (Migration protokoll_ohne_arbeitsstand)
        'eingangserkennung',
        // Zähler der letzten Zusammenfassung je Konto, täglich überschrieben, keine Fachdaten (Migration zusammenfassung)
        'benutzer_zusammenfassung',
        // Adressverzeichnis: Referenzdaten aus OpenStreetMap, jede Ladung ersetzt Millionen Zeilen (E-55)
        'adressverzeichnis', 'adressverzeichnis_strasse', 'adressverzeichnis_strasse_a', 'adressverzeichnis_strasse_b', 'adressverzeichnis_ladung',
        'cache', 'cache_locks', 'failed_jobs', 'job_batches', 'jobs', 'migrations', 'password_reset_tokens', 'sessions',
    ];

    /** Tabellen, auf die die Anwendung gar nicht zugreift */
    private const array OHNE_ANWENDUNGSRECHT = ['migrations'];

    #[Test]
    public function jede_fachliche_tabelle_fuehrt_das_aenderungsprotokoll(): void
    {
        $ohne = array_column(DB::select(
            "select c.relname as tabelle from pg_class c join pg_namespace n on n.oid = c.relnamespace
              where n.nspname = current_schema() and c.relkind in ('r', 'p')
                and not exists (select 1 from pg_trigger t join pg_proc p on p.oid = t.tgfoid
                                 where t.tgrelid = c.oid and not t.tgisinternal and p.proname like '%protokoll%')
              order by 1",
        ), 'tabelle');

        $this->assertSame([], array_values(array_diff($ohne, self::OHNE_AENDERUNGSPROTOKOLL)),
            'Diese Tabellen haben keinen Protokoll-Trigger: in der Migration Protokoll::fuehren(...) aufrufen oder hier begründet ausnehmen.');
    }

    #[Test]
    public function geldbetraege_haben_den_typ_betrag(): void
    {
        // Eine Breite für alle Beträge (Domäne betrag, Migration betrag_ki_auftrag_tote_spalten). Eine neue Spalte
        // „numeric(…)“ fällt hier auf: als betrag anlegen.
        $ohne = array_column(DB::select(
            "select c.relname || '.' || a.attname as spalte
               from pg_attribute a join pg_class c on c.oid = a.attrelid join pg_namespace n on n.oid = c.relnamespace
              where n.nspname = current_schema() and c.relkind in ('r', 'p') and a.attnum > 0 and not a.attisdropped
                and a.atttypid = 'numeric'::regtype
              order by 1",
        ), 'spalte');

        $this->assertSame([], $ohne, 'Diese Spalten sind numeric statt betrag.');
    }

    #[Test]
    public function die_anwendung_hat_auf_jede_tabelle_ein_ausdrueckliches_recht(): void
    {
        $ohne = array_column(DB::select(
            "select c.relname as tabelle from pg_class c join pg_namespace n on n.oid = c.relnamespace
              where n.nspname = current_schema() and c.relkind in ('r', 'p')
                and not has_table_privilege(?, c.oid, 'select')
              order by 1",
            [Rechte::ANWENDUNG],
        ), 'tabelle');

        $this->assertSame([], array_values(array_diff($ohne, self::OHNE_ANWENDUNGSRECHT)),
            'Diese Tabellen sind für die Anwendung unsichtbar: in der Migration Rechte::schreiben/anfuegen/lesen(...) vergeben.');
    }

    #[Test]
    public function unveraenderliche_tabellen_darf_die_anwendung_weder_aendern_noch_loeschen(): void
    {
        $verstoesse = array_column(DB::select(
            "select c.relname as tabelle from pg_class c join pg_namespace n on n.oid = c.relnamespace
              where n.nspname = current_schema() and c.relkind in ('r', 'p')
                and exists (select 1 from pg_trigger t where t.tgrelid = c.oid and t.tgname = 'unveraenderlich')
                and (has_table_privilege(?, c.oid, 'delete') or has_table_privilege(?, c.oid, 'truncate'))
              order by 1",
            [Rechte::ANWENDUNG, Rechte::ANWENDUNG],
        ), 'tabelle');

        $this->assertSame([], $verstoesse, 'Unveränderliche Tabellen (G5) bekommen nur Rechte::anfuegen.');
    }

    /**
     * Fachlich unveränderliche Tabellen, die allein über die Rechte der Anwendung geschützt sind (G5, E-23):
     * Die Anwendung darf anfügen, aber weder löschen noch eine andere als die genannten Spalten ändern.
     * Ersetzt seit 23.11.2026 die Einzeltests „… ist unveränderlich“ in den Feature-Tests, die je Tabelle
     * nur ein UPDATE scheitern ließen. Tabellen, die ein Trigger schützt (z. B. adressabgleich_ergebnis,
     * versammlung_anmeldung, buchung), prüfen weiter ihre eigenen Tests.
     */
    private const array NUR_ANFUEGEN = [
        'nachkontrolle_ereignis' => [],
        // Abschluss Verwendungsnachweis (E-37); Betreuer und Empfängerart zählen nur heute (2.12.2026, Verlauf im Protokoll)
        'antrag' => ['rueckforderung', 'nachweis_bemerkung', 'nachweis_ergebnis', 'nachweis_geprueft_am', 'nachweis_geprueft_von', 'betreuer_id', 'empfaengerart'],
        'antrag_version' => [],
        'antrag_status' => [],
        'antrag_status_uebergang' => [],
        'veranstaltung_anmeldung_ereignis' => [],
        'kontoabgleich' => ['beleg_id'],                     // nur der Beleg wird nachgereicht
        'beschluss' => [],
        'beschluss_verweis' => [],
        'rolle_zuweisung' => ['gueltig', 'entschieden_von', 'entschieden_am', 'status'],
        // Anker; das Dokument wird nachgereicht, Erteilungsdatum und -weg nur mit Korrekturzeile (Trigger sepa_mandat_schuetzen)
        'sepa_mandat' => ['dokument_id', 'erteilt_am', 'erteilungsweg'],
        'sepa_mandat_aenderung' => [],
        'vorabankuendigung_aenderung' => [],
        'dokument_version' => ['sichtkontrolle_von', 'sichtkontrolle_am', 'seitenzahl'], // Seitenzahl einmal nachgetragen (Trigger)
    ];

    #[Test]
    public function nur_anfuegbare_tabellen_lassen_sich_weder_aendern_noch_loeschen(): void
    {
        $verstoesse = [];
        foreach (self::NUR_ANFUEGEN as $tabelle => $erlaubt) {
            $this->assertTrue((bool) DB::scalar('select to_regclass(?) is not null', [$tabelle]), "Tabelle {$tabelle} fehlt");
            if (DB::scalar('select has_table_privilege(?, ?, ?)', [Rechte::ANWENDUNG, $tabelle, 'delete'])) {
                $verstoesse[] = "{$tabelle}: löschen";
            }
            $aenderbar = array_column(DB::select(
                "select a.attname as spalte from pg_attribute a
                  where a.attrelid = ?::regclass and a.attnum > 0 and not a.attisdropped
                    and has_column_privilege(?, a.attrelid, a.attnum, 'update')
                  order by 1",
                [$tabelle, Rechte::ANWENDUNG],
            ), 'spalte');
            foreach (array_diff($aenderbar, $erlaubt) as $spalte) {
                $verstoesse[] = "{$tabelle}.{$spalte}: ändern";
            }
        }

        $this->assertSame([], $verstoesse, 'Unveränderliche Tabellen bekommen nur Rechte::anfuegen, einzelne Spalten nur begründet.');
    }

    #[Test]
    public function die_anwendung_kann_das_aenderungsprotokoll_nur_lesen(): void
    {
        foreach (['insert', 'update', 'delete', 'truncate'] as $recht) {
            $this->assertFalse((bool) DB::scalar('select has_table_privilege(?, ?, ?)', [Rechte::ANWENDUNG, 'aenderungsprotokoll', $recht]), $recht);
        }
    }

    /**
     * Audit 20.11.2026, B-15: Eine Funktion, die als Eigentümer läuft (SECURITY DEFINER), darf nicht jede
     * Rolle aufrufen. PostgreSQL gibt das Ausführen sonst jedem (PUBLIC), solange niemand es entzieht.
     * Trigger-Funktionen zählen nicht: Sie lassen sich nicht direkt aufrufen.
     */
    #[Test]
    public function funktionen_mit_eigentuemerrechten_darf_nicht_jede_rolle_aufrufen(): void
    {
        $offen = DB::select(<<<'SQL'
            SELECT p.oid::regprocedure::text AS funktion
            FROM pg_proc p
            JOIN pg_namespace n ON n.oid = p.pronamespace
            WHERE n.nspname = current_schema() AND p.prosecdef AND p.prorettype <> 'trigger'::regtype
              AND EXISTS (SELECT FROM aclexplode(coalesce(p.proacl, acldefault('f', p.proowner))) a
                          WHERE a.grantee = 0 AND a.privilege_type = 'EXECUTE')
            SQL);

        $this->assertSame([], array_column($offen, 'funktion'), 'Bitte in der Migration: REVOKE ALL ON FUNCTION … FROM PUBLIC');
    }

    /**
     * Audit 20.11.2026, B-11, E-47: Jeder Fremdschlüssel hat einen Index, außer auf Benutzerkonten und Kataloge
     * (Fremdschluesselindizes::OHNE_INDEX). Eine neue Migration mit Fremdschlüssel legt ihn gleich mit an.
     */
    #[Test]
    public function jeder_fremdschluessel_hat_einen_index(): void
    {
        $fehlend = array_map(
            fn (array $fk): string => $fk['tabelle'].' ('.implode(', ', $fk['spalten']).') → '.$fk['ziel'],
            Fremdschluesselindizes::fehlende(),
        );

        $this->assertSame([], $fehlend, 'Bitte in der Migration einen Index anlegen (oder Fremdschluesselindizes::anlegen()); ist das Ziel ein Katalog, dort in OHNE_INDEX aufnehmen');
    }
}

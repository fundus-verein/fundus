<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Änderungsprotokoll mit Hash-Kette (Fachkonzept 5.3, G10, G12; Entscheidung E-05).
 *
 * Idee in drei Sätzen:
 *  1. Jede Fachtabelle bekommt einen Trigger. Bei INSERT, UPDATE und DELETE schreibt die
 *     DATENBANK selbst einen Eintrag ins Protokoll, mit vollständigem altem und neuem Wert.
 *     Das erfasst auch Änderungen, die an der Anwendung vorbei passieren (Konsole, SQL).
 *  2. Jeder Eintrag enthält den Hash seines Vorgängers. Wird ein alter Eintrag nachträglich
 *     geändert oder gelöscht, passt die Kette nicht mehr; protokoll_pruefen() findet die Stelle.
 *  3. Das Protokoll ist für alle unveränderlich (Trigger verbietet UPDATE/DELETE/TRUNCATE).
 *     Ein Superuser kann Trigger abschalten, aber nicht unbemerkt: Der tägliche Prüfwert
 *     (letzter Hash) geht an Vorsitz und Kassenprüfung und lässt sich später vergleichen.
 *
 * Wer und warum: Die Anwendung setzt vor dem Schreiben Kontextwerte (App\Support\Protokoll\Kontext),
 * der Trigger liest sie mit fundus_kontext(). Fehlt der Kontext, gilt der Eintrag als "technisch".
 *
 * Eine Fachtabelle schließt man in ihrer eigenen Migration an mit:
 *     App\Support\Datenbank\Protokoll::fuehren('tabelle');
 */
return new class extends Migration
{
    public function up(): void
    {
        // Alle Funktionen setzen ihren Suchpfad selbst (SET search_path), damit sie auch aus einer
        // Sitzung mit anderem Suchpfad (z. B. psql als postgres) die Fundus-Tabellen finden.

        // ------------------------------------------------------------------ Kontext lesen
        // Liest einen Wert, den die Anwendung mit set_config('fundus.<name>', ...) gesetzt hat.
        // Leere Werte werden zu NULL. "true" als zweites Argument: kein Fehler, wenn nie gesetzt.
        DB::statement(<<<'SQL'
            CREATE FUNCTION fundus_kontext(name text) RETURNS text
            LANGUAGE sql STABLE SET search_path = fundus, public
            AS $$ SELECT nullif(current_setting('fundus.' || name, true), '') $$
        SQL);

        // ------------------------------------------------------------------ Tabelle
        DB::statement(<<<'SQL'
            CREATE TABLE aenderungsprotokoll (
                lfd_nr        bigint      PRIMARY KEY,            -- fortlaufend und lückenlos, beginnt bei 1
                tabelle       text        NOT NULL,               -- welche Tabelle
                datensatz     text,                               -- Schlüssel der Zeile (meist id)
                aktion        text        NOT NULL CHECK (aktion IN ('INSERT', 'UPDATE', 'DELETE')),
                alt           jsonb,                              -- ganze Zeile vorher (bei UPDATE, DELETE)
                neu           jsonb,                              -- ganze Zeile nachher (bei INSERT, UPDATE)
                benutzer_id   bigint,                             -- wer (Kennung, keine E-Mail)
                aenderungsart text,                               -- Ersterfassung, Fortschreibung, Korrektur, Import …
                quelle        text,                               -- Verwaltung, Portal, Formular, Import, Konsole
                vorgang       text,                               -- fasst Einträge einer fachlichen Aktion zusammen
                bezug         text,                               -- Beleg der Änderung: Beschluss, Brief, Nachricht …
                kommentar     text,                               -- Begründung (Pflicht bei Korrektur)
                zeitpunkt     timestamptz NOT NULL,               -- sekundengenau, von der Datenbank gesetzt
                transaktion   bigint      NOT NULL,               -- Datenbank-Transaktion (gleiche Nr. = gleicher Vorgang)
                vorher_hash   bytea       NOT NULL,               -- Hash des Vorgängers (beim ersten: 0x00)
                hash          bytea       NOT NULL                -- SHA-256 über vorher_hash und Inhalt
            )
        SQL);
        DB::statement('CREATE INDEX aenderungsprotokoll_datensatz ON aenderungsprotokoll (tabelle, datensatz)');
        DB::statement('CREATE INDEX aenderungsprotokoll_zeitpunkt ON aenderungsprotokoll (zeitpunkt)');

        // ------------------------------------------------------------------ Hash eines Eintrags
        // SHA-256 über den Vorgänger-Hash und eine kanonische Textform des Inhalts.
        // jsonb sortiert Schlüssel immer gleich, die Textform ist daher stabil.
        // Zeitpunkt als Text in UTC, damit die Zeitzone der Sitzung keine Rolle spielt.
        DB::statement(<<<'SQL'
            CREATE FUNCTION protokoll_hash(p aenderungsprotokoll) RETURNS bytea
            LANGUAGE sql IMMUTABLE SET search_path = fundus, public
            AS $$
              SELECT sha256(p.vorher_hash || convert_to(jsonb_build_object(
                'lfd_nr', p.lfd_nr, 'tabelle', p.tabelle, 'datensatz', p.datensatz, 'aktion', p.aktion,
                'alt', p.alt, 'neu', p.neu, 'benutzer_id', p.benutzer_id, 'aenderungsart', p.aenderungsart,
                'quelle', p.quelle, 'vorgang', p.vorgang, 'bezug', p.bezug, 'kommentar', p.kommentar,
                'zeitpunkt', to_char(p.zeitpunkt AT TIME ZONE 'UTC', 'YYYY-MM-DD"T"HH24:MI:SS.US"Z"'),
                'transaktion', p.transaktion)::text, 'UTF8'))
            $$
        SQL);

        // ------------------------------------------------------------------ Trigger-Funktion
        // SECURITY DEFINER: läuft mit den Rechten des Eigentümers (fundus_owner). So kann der
        // Trigger ins Protokoll schreiben, obwohl die Anwendung selbst es nur lesen darf.
        // Argument 0 (optional): Name der Schlüsselspalte, Vorgabe "id".
        DB::statement(<<<'SQL'
            CREATE FUNCTION protokolliere() RETURNS trigger
            LANGUAGE plpgsql SECURITY DEFINER SET search_path = fundus, public
            AS $$
            DECLARE
              e       aenderungsprotokoll;
              letzter aenderungsprotokoll;
              zeile   jsonb := to_jsonb(coalesce(NEW, OLD));
              schluessel text := coalesce(TG_ARGV[0], 'id');
            BEGIN
              -- Nur ein Schreiber gleichzeitig, damit die Kette eindeutig bleibt.
              -- Die Sperre endet automatisch mit der Transaktion.
              PERFORM pg_advisory_xact_lock(hashtextextended('fundus:aenderungsprotokoll', 0));
              SELECT * INTO letzter FROM aenderungsprotokoll ORDER BY lfd_nr DESC LIMIT 1;

              e.lfd_nr        := coalesce(letzter.lfd_nr, 0) + 1;
              e.vorher_hash   := coalesce(letzter.hash, '\x00'::bytea);
              e.tabelle       := TG_TABLE_NAME;
              e.datensatz     := zeile ->> schluessel;
              e.aktion        := TG_OP;
              e.alt           := CASE WHEN TG_OP <> 'INSERT' THEN to_jsonb(OLD) END;
              e.neu           := CASE WHEN TG_OP <> 'DELETE' THEN to_jsonb(NEW) END;
              e.benutzer_id   := fundus_kontext('benutzer_id')::bigint;
              e.aenderungsart := fundus_kontext('aenderungsart');
              e.quelle        := fundus_kontext('quelle');
              e.vorgang       := fundus_kontext('vorgang');
              e.bezug         := fundus_kontext('bezug');
              e.kommentar     := fundus_kontext('kommentar');
              -- Auf Mikrosekunden runden, so wie timestamptz speichert; sonst wiche der Hash ab.
              e.zeitpunkt     := date_trunc('microseconds', clock_timestamp());
              e.transaktion   := txid_current();
              e.hash          := protokoll_hash(e);

              INSERT INTO aenderungsprotokoll SELECT e.*;
              RETURN NULL;   -- AFTER-Trigger: Rückgabewert wird ignoriert
            END
            $$
        SQL);

        // ------------------------------------------------------------------ Prüfung der Kette
        // Liefert: erste lfd_nr, an der etwas nicht stimmt (NULL = alles in Ordnung),
        // Anzahl der Einträge und den letzten Hash (= Prüfwert für die tägliche Mail).
        DB::statement(<<<'SQL'
            CREATE FUNCTION protokoll_pruefen()
              RETURNS TABLE (erste_abweichung bigint, eintraege bigint, letzter_hash text)
            LANGUAGE sql STABLE SET search_path = fundus, public
            AS $$
              WITH kette AS (
                SELECT p.lfd_nr, p.hash,
                       p.hash = protokoll_hash(p)                               AS inhalt_ok,
                       p.vorher_hash = coalesce(lag(p.hash) OVER w, '\x00'::bytea) AS kette_ok,
                       p.lfd_nr = row_number() OVER w                           AS lueckenlos
                  FROM aenderungsprotokoll p
                WINDOW w AS (ORDER BY p.lfd_nr))
              SELECT (SELECT min(lfd_nr) FROM kette WHERE NOT (inhalt_ok AND kette_ok AND lueckenlos)),
                     (SELECT count(*) FROM kette),
                     (SELECT encode(hash, 'hex') FROM kette ORDER BY lfd_nr DESC LIMIT 1)
            $$
        SQL);

        // ------------------------------------------------------------------ Unveränderlich
        DB::statement(<<<'SQL'
            CREATE FUNCTION unveraenderlich() RETURNS trigger
            LANGUAGE plpgsql SET search_path = fundus, public
            AS $$ BEGIN RAISE EXCEPTION '% auf % ist nicht erlaubt (unveränderlich)', TG_OP, TG_TABLE_NAME; END $$
        SQL);
        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON aenderungsprotokoll
                       FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        // TRUNCATE löst keine Zeilentrigger aus, deshalb ein eigener Anweisungstrigger.
        DB::statement('CREATE TRIGGER kein_truncate BEFORE TRUNCATE ON aenderungsprotokoll
                       FOR EACH STATEMENT EXECUTE FUNCTION unveraenderlich()');

        // ------------------------------------------------------------------ Rechte
        // Die Anwendung darf das Protokoll nur lesen und die Kette prüfen.
        Rechte::lesen('aenderungsprotokoll');
        DB::statement('GRANT EXECUTE ON FUNCTION protokoll_pruefen() TO '.Rechte::ANWENDUNG);
    }
};

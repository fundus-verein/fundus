<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Vorschläge der KI-Vorbelegung für die Aufnahmemaske (Fachkonzept 11.9 Stufe 3, E-15; 21.11.2026).
 *
 *   aufnahmevorschlag  je Version einer Beitrittserklärung höchstens ein Vorschlag: was ein Sprachmodell
 *                      (lokal, Ollama) aus dem gelesenen Text als Felder der Aufnahmemaske vorschlägt
 *
 * Der Vorschlag ändert nie selbst Fachdaten (I35): Ein Mensch öffnet die Aufnahmemaske, prüft und speichert.
 * Danach steht hier das Ergebnis (übernommen oder geändert) und welche Felder der Mensch geändert hat
 * (nur die Namen), für die Trefferquote je Dokumentart (11.9 „Nachvollziehbar“).
 *
 * Die vorgeschlagenen Werte enthalten Name, Anschrift und IBAN. Sie stehen deshalb nur verschlüsselt in
 * `felder` (Laravel Crypt mit dem APP_KEY, wie die IBAN in bankverbindung_zustand, E-08) und werden
 * geleert, sobald das Ergebnis feststeht: Dann stehen die Daten ohnehin in den Stammdaten (Datenminimierung,
 * Art. 5 DSGVO). Der gelesene Text selbst wird nie gespeichert, wie bei der Stapelerkennung.
 *
 * Mit der Dokumentversion verschwindet auch der Vorschlag (ON DELETE CASCADE).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE aufnahmevorschlag (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                dokumentversion_id bigint      NOT NULL UNIQUE REFERENCES dokumentversion (id) ON DELETE CASCADE,
                -- in Arbeit: das Modell rechnet; fertig: Vorschlag liegt bereit; fehler: nächster Versuch später
                status             text        NOT NULL CHECK (status IN ('in_arbeit', 'fertig', 'fehler')),
                -- Verfahren und Modell, z. B. „tesseract+ollama:qwen3:4b“ (11.9: Vorschlag mit Verfahren speichern)
                verfahren          text        NOT NULL CHECK (btrim(verfahren) <> ''),
                -- verschlüsseltes JSON {felder: {...}, hinweise: [...]}; leer bei Fehler und nach dem Ergebnis
                felder             text,
                fehler             text,
                versuche           smallint    NOT NULL DEFAULT 1 CHECK (versuche BETWEEN 1 AND 10),
                naechster_versuch  timestamptz,
                dauer_ms           integer     CHECK (dauer_ms >= 0),
                ergebnis           text        CHECK (ergebnis IN ('uebernommen', 'geaendert')),
                -- Namen der Felder, die der Mensch anders gespeichert hat als vorgeschlagen (keine Werte)
                geaenderte_felder  text[],
                partner_id         bigint      REFERENCES partner (id),
                CONSTRAINT aufnahmevorschlag_ergebnis CHECK (
                    (ergebnis IS NULL AND geaenderte_felder IS NULL AND partner_id IS NULL)
                    OR (ergebnis IS NOT NULL AND geaenderte_felder IS NOT NULL AND partner_id IS NOT NULL AND felder IS NULL AND status = 'fertig')),
                CONSTRAINT aufnahmevorschlag_fehler CHECK (status <> 'fehler' OR (fehler IS NOT NULL AND felder IS NULL))
            )
        SQL);
        // Die Suche nach fälligen Versuchen läuft jede Minute; ohne Index wäre das ein Seq Scan über alle Vorschläge
        DB::statement("CREATE INDEX aufnahmevorschlag_fehler_index ON aufnahmevorschlag (naechster_versuch) WHERE status = 'fehler'");

        // Ein festgestelltes Ergebnis ist ein Nachweis für die Trefferquote: nicht mehr umschreiben.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION aufnahmevorschlag_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF OLD.ergebnis IS NOT NULL THEN
                    RAISE EXCEPTION 'Das Ergebnis dieses Vorschlags steht schon fest.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.dokumentversion_id IS DISTINCT FROM OLD.dokumentversion_id THEN
                    RAISE EXCEPTION 'Ein Vorschlag gehört fest zu seiner Dokumentversion.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER aufnahmevorschlag_schuetzen
                BEFORE UPDATE ON aufnahmevorschlag
                FOR EACH ROW EXECUTE FUNCTION aufnahmevorschlag_schuetzen();
        SQL);

        Protokoll::fuehren('aufnahmevorschlag');
        // Löschen nur über die Dokumentversion (Kaskade); die Anwendung löscht nie selbst
        DB::statement('GRANT SELECT, INSERT, UPDATE ON TABLE aufnahmevorschlag TO '.Rechte::ANWENDUNG);
        DB::statement('GRANT USAGE ON SEQUENCE aufnahmevorschlag_id_seq TO '.Rechte::ANWENDUNG);
    }
};

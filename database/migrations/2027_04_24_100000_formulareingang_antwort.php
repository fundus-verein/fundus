<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Antwort auf eine Kontaktanfrage aus dem öffentlichen Formular (Fachkonzept 11.6, 15.1; 1.12.2026, Entscheidung
 * „Über Fundus, auch ohne Partner“). Vorher war „Per E-Mail antworten“ ein mailto-Link: Die Antwort lief am Ausgang und
 * am Änderungsprotokoll vorbei.
 *
 * Wer das Kontaktformular schickt, ist meist (noch) kein Partner. Darum ist die Antwort keine `nachricht` (die gehört
 * immer zu einem Partner und folgt der Kanalwahl), sondern hängt am Formulareingang, wie eine Weiterleitung an ihrer
 * Eingangsmail. Sie geht an die Adresse des Formulars, an die schon der Bestätigungslink ging, und wie jede
 * Einzelnachricht erst nach der Freigabe im Ausgang hinaus (11.3).
 *
 *   formulareingang_antwort            Ereignis: Betreff, Text und die fertige Mail (Momentaufnahme wie bei `nachricht`)
 *   formulareingang_antwort_ereignis   Ereignis: freigegeben, verworfen, versendet, fehlgeschlagen
 *
 * Hart in der Datenbank:
 *  - Eine Antwort gibt es nur auf einen bestätigten Eingang des Kontaktformulars (auch nachdem er erledigt ist).
 *  - Je Antwort höchstens eine Entscheidung und höchstens ein „versendet“; „versendet“ und „fehlgeschlagen“ nur nach
 *    „freigegeben“: Nichts geht am Ausgang vorbei hinaus.
 *
 * Beide Tabellen nur anfügen, protokolliert. Indizes nur auf den Fremdschlüsseln (E-47).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE formulareingang_antwort (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                formulareingang_id bigint      NOT NULL REFERENCES formulareingang (id),
                betreff            text        NOT NULL CHECK (btrim(betreff) <> ''),
                -- der eingegebene Text (Markdown), zum Anzeigen im Ausgang
                text               text        NOT NULL CHECK (btrim(text) <> ''),
                -- die fertige Mail mit Rahmen, genau so wird sie versendet
                inhalt_html        text        NOT NULL,
                inhalt_text        text        NOT NULL,
                erstellt_von       bigint      NOT NULL REFERENCES users (id),
                erstellt_am        timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE INDEX formulareingang_antwort_formulareingang_index ON formulareingang_antwort (formulareingang_id)');

        DB::statement(<<<'SQL'
            CREATE TABLE formulareingang_antwort_ereignis (
                id                         bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                formulareingang_antwort_id bigint      NOT NULL REFERENCES formulareingang_antwort (id),
                ereignis                   text        NOT NULL CHECK (ereignis IN ('freigegeben', 'verworfen', 'versendet', 'fehlgeschlagen')),
                durch                      bigint      REFERENCES users (id),
                zeitpunkt                  timestamptz NOT NULL DEFAULT now(),
                detail                     text,
                message_id                 text,
                CONSTRAINT formulareingang_antwort_entscheidung_durch CHECK ((ereignis IN ('freigegeben', 'verworfen')) = (durch IS NOT NULL)),
                CONSTRAINT formulareingang_antwort_fehler_mit_detail CHECK (ereignis <> 'fehlgeschlagen' OR btrim(coalesce(detail, '')) <> '')
            )
        SQL);
        DB::statement('CREATE INDEX formulareingang_antwort_ereignis_antwort_index ON formulareingang_antwort_ereignis (formulareingang_antwort_id)');
        DB::statement("CREATE UNIQUE INDEX formulareingang_antwort_eine_entscheidung ON formulareingang_antwort_ereignis (formulareingang_antwort_id) WHERE ereignis IN ('freigegeben', 'verworfen')");
        DB::statement("CREATE UNIQUE INDEX formulareingang_antwort_einmal_versendet ON formulareingang_antwort_ereignis (formulareingang_antwort_id) WHERE ereignis = 'versendet'");

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_formulareingang_antwort() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM formulareingang
                                WHERE id = NEW.formulareingang_id AND art = 'kontakt' AND status <> 'unbestaetigt') THEN
                    RAISE EXCEPTION 'Antworten gibt es nur auf bestätigte Kontaktanfragen.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER formulareingang_antwort_pruefen BEFORE INSERT ON formulareingang_antwort
                FOR EACH ROW EXECUTE FUNCTION pruefe_formulareingang_antwort();

            CREATE FUNCTION pruefe_formulareingang_antwort_ereignis() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.ereignis IN ('versendet', 'fehlgeschlagen') AND NOT EXISTS (
                    SELECT 1 FROM formulareingang_antwort_ereignis
                     WHERE formulareingang_antwort_id = NEW.formulareingang_antwort_id AND ereignis = 'freigegeben') THEN
                    RAISE EXCEPTION 'Die Antwort ist nicht freigegeben.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.ereignis = 'verworfen' AND NEW.detail IS NOT NULL AND btrim(NEW.detail) = '' THEN
                    RAISE EXCEPTION 'Ein leerer Grund ist kein Grund.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER formulareingang_antwort_ereignis_pruefen BEFORE INSERT ON formulareingang_antwort_ereignis
                FOR EACH ROW EXECUTE FUNCTION pruefe_formulareingang_antwort_ereignis();
        SQL);

        DB::statement("COMMENT ON TABLE formulareingang_antwort IS 'Post & Dokumente: Antwort auf eine Kontaktanfrage aus dem öffentlichen Formular'");
        DB::statement("COMMENT ON TABLE formulareingang_antwort_ereignis IS 'Post & Dokumente: Freigabe oder Versand einer Antwort auf eine Kontaktanfrage'");

        foreach (['formulareingang_antwort', 'formulareingang_antwort_ereignis'] as $tabelle) {
            Protokoll::fuehren($tabelle);
            Rechte::anfuegen($tabelle);
        }
    }
};

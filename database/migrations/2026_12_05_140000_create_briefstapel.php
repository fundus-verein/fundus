<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Briefe und Briefstapel (Fachkonzept 11.5, 5.4.8; Layout E-14).
 *
 *   nachricht.inhalt_satz       Momentaufnahme eines Briefs als Daten für den Satz: Anschriftfeld
 *                               (Zeilen), Ort und Datum, Betreff, Text als Absätze und Listen
 *   aussendung_empfaenger.anschrift_id
 *                               die Anschrift, die die Kanalwahl gewählt hat; aus ihr entsteht
 *                               bei der Freigabe das Anschriftfeld
 *   briefstapel                 Ereignis: eine druckfertige Datei mit allen Briefen einer Aussendung
 *                               bzw. allen offenen Einzelbriefen, nach PLZ sortiert; Pfad und Prüfsumme
 *   briefstapel_brief           Ereignis: welcher Brief in welchem Stapel an welcher Stelle steht.
 *                               Jeder Brief steht in höchstens einem Stapel
 *   briefstapel_ereignis        Ereignis: gedruckt bzw. zur Post gegeben (mit Datum und Porto), je einmal.
 *                               Erst „zur Post gegeben“ gilt als versendet (Fristen der MV-Einladung)
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE nachricht ADD COLUMN inhalt_satz jsonb');
        // NOT VALID: gilt für neue Briefe; ältere Testdaten ohne Satz bleiben lesbar
        DB::statement("ALTER TABLE nachricht ADD CONSTRAINT nachricht_brief_mit_satz CHECK (kanal <> 'brief' OR jsonb_typeof(inhalt_satz) = 'object') NOT VALID");
        DB::statement('ALTER TABLE aussendung_empfaenger ADD COLUMN anschrift_id bigint REFERENCES anschrift (id)');

        DB::statement(<<<'SQL'
            CREATE TABLE briefstapel (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                bezeichnung   text        NOT NULL CHECK (btrim(bezeichnung) <> ''),
                aussendung_id bigint      REFERENCES aussendung (id),
                datei         text        NOT NULL,
                sha256        text        NOT NULL CHECK (sha256 ~ '^[0-9a-f]{64}$'),
                erstellt_von  bigint      NOT NULL REFERENCES users (id),
                erstellt_am   timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE briefstapel_brief (
                nachricht_id   bigint PRIMARY KEY REFERENCES nachricht (id),
                briefstapel_id bigint NOT NULL REFERENCES briefstapel (id),
                nr             int    NOT NULL CHECK (nr > 0),
                CONSTRAINT briefstapel_brief_nr_eindeutig UNIQUE (briefstapel_id, nr)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE briefstapel_ereignis (
                briefstapel_id bigint      NOT NULL REFERENCES briefstapel (id),
                ereignis       text        NOT NULL CHECK (ereignis IN ('gedruckt', 'zur_post')),
                am             date        NOT NULL,
                porto_cent     int         CHECK (porto_cent >= 0),
                durch          bigint      NOT NULL REFERENCES users (id),
                zeitpunkt      timestamptz NOT NULL DEFAULT now(),
                PRIMARY KEY (briefstapel_id, ereignis),
                CONSTRAINT briefstapel_porto_nur_zur_post CHECK (ereignis = 'zur_post' OR porto_cent IS NULL)
            )
        SQL);

        DB::unprepared(<<<'SQL'
            -- Nur Briefe in einen Stapel, und nur Briefe derselben Aussendung, wenn der Stapel zu einer gehört
            CREATE FUNCTION pruefe_briefstapel_brief() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM nachricht n JOIN briefstapel s ON s.id = NEW.briefstapel_id
                     WHERE n.id = NEW.nachricht_id AND n.kanal = 'brief'
                       AND n.aussendung_id IS NOT DISTINCT FROM s.aussendung_id) THEN
                    RAISE EXCEPTION 'In einen Briefstapel gehören nur Briefe, bei einer Aussendung nur ihre eigenen.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER briefstapel_brief_pruefen BEFORE INSERT ON briefstapel_brief
                FOR EACH ROW EXECUTE FUNCTION pruefe_briefstapel_brief();

            -- „zur Post“ erst nach „gedruckt“ und nicht vor dem Druck
            CREATE FUNCTION pruefe_briefstapel_ereignis() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_gedruckt date;
            BEGIN
                IF NEW.ereignis = 'zur_post' THEN
                    SELECT am INTO v_gedruckt FROM briefstapel_ereignis WHERE briefstapel_id = NEW.briefstapel_id AND ereignis = 'gedruckt';
                    IF v_gedruckt IS NULL OR NEW.am < v_gedruckt THEN
                        RAISE EXCEPTION 'Ein Briefstapel geht erst nach dem Druck zur Post.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER briefstapel_ereignis_pruefen BEFORE INSERT ON briefstapel_ereignis
                FOR EACH ROW EXECUTE FUNCTION pruefe_briefstapel_ereignis();
        SQL);

        Protokoll::fuehren('briefstapel');
        Protokoll::fuehren('briefstapel_brief', 'nachricht_id');
        Protokoll::fuehren('briefstapel_ereignis', 'briefstapel_id');
        Rechte::anfuegen('briefstapel', 'briefstapel_brief', 'briefstapel_ereignis');
    }
};

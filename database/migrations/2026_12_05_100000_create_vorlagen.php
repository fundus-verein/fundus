<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kommunikations-Kern, Teil 2: Vorlagen (Fachkonzept 5.4.8, 11.3).
 *
 *   vorlage           Anker: Zweck und Kanal, beides fest. Eine Vorlage je Kanal, weil E-Mail-Text und
 *                     Brief sich unterscheiden dürfen (11.3).
 *   vorlage_fassung   Ereignis: jede Änderung ist eine neue Fassung mit „gilt ab“ (versioniert, 5.4.8).
 *                     Es gilt die Fassung mit dem spätesten Beginn bis zum Stichtag. Eine Aussendung
 *                     verweist später auf genau eine Fassung, darum wird nie etwas überschrieben.
 *
 * Der Text ist Markdown mit Platzhaltern {{name}} (technik/abwaegung-brief-mail-layout.md): eine Quelle
 * für E-Mail (HTML und Text) und Brief (Typst). Welche Platzhalter es gibt, weiß die Anwendung
 * (App\Kommunikation\Platzhalter); unbekannte lehnt sie beim Speichern ab.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE vorlage (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                zweck       text        NOT NULL REFERENCES kommunikationszweck (schluessel),
                kanal       text        NOT NULL CHECK (kanal IN ('email', 'brief')),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE vorlage_fassung (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                vorlage_id      bigint      NOT NULL REFERENCES vorlage (id),
                version         integer     NOT NULL CHECK (version > 0),
                gilt_ab         date        NOT NULL,
                bezeichnung     text        NOT NULL CHECK (btrim(bezeichnung) <> ''),
                betreff         text        NOT NULL CHECK (btrim(betreff) <> ''),
                text            text        NOT NULL CHECK (btrim(text) <> ''),
                aenderungsgrund text,
                erstellt_von    bigint      REFERENCES users (id),
                erstellt_am     timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT vorlage_fassung_version_eindeutig UNIQUE (vorlage_id, version),
                CONSTRAINT vorlage_fassung_beginn_eindeutig UNIQUE (vorlage_id, gilt_ab),
                CONSTRAINT vorlage_fassung_grund CHECK (version = 1 OR btrim(coalesce(aenderungsgrund, '')) <> '')
            )
        SQL);

        // Versionen lückenlos und der Kanal muss für den Zweck zulässig sein. Sperre je Vorlage, damit zwei
        // gleichzeitige Fassungen nicht dieselbe Nummer bekommen.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_vorlage_fassung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                letzte integer;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('vorlage_fassung'), NEW.vorlage_id::int);
                SELECT coalesce(max(version), 0) INTO letzte FROM vorlage_fassung WHERE vorlage_id = NEW.vorlage_id;
                IF NEW.version <> letzte + 1 THEN
                    RAISE EXCEPTION 'Die nächste Fassung hat die Nummer %.', letzte + 1 USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER vorlage_fassung_pruefen BEFORE INSERT ON vorlage_fassung
                FOR EACH ROW EXECUTE FUNCTION pruefe_vorlage_fassung();

            CREATE FUNCTION pruefe_vorlage_kanal() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                -- „alle“ ist nur die allgemeine Kommunikationsvorgabe, kein Zweck einer Nachricht
                IF NEW.zweck = 'alle' OR NOT EXISTS (SELECT 1 FROM kommunikationszweck WHERE schluessel = NEW.zweck AND NEW.kanal = ANY (kanaele)) THEN
                    RAISE EXCEPTION 'Für diesen Zweck ist der Kanal „%“ nicht vorgesehen.', NEW.kanal USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER vorlage_kanal_pruefen BEFORE INSERT ON vorlage
                FOR EACH ROW EXECUTE FUNCTION pruefe_vorlage_kanal();
        SQL);

        Protokoll::fuehren('vorlage');
        Protokoll::fuehren('vorlage_fassung');
        Rechte::anfuegen('vorlage', 'vorlage_fassung');
    }
};

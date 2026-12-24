<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kommunikations-Kern, Teil 3: Aussendungen und Nachrichten (Fachkonzept 5.4.8, 11.3, I69).
 *
 *   aussendung              Ereignis: Zweck, Vorlagenfassung je Kanal, Empfängerauswahl als Momentaufnahme
 *                           (Art, Gruppe bzw. Filter, Klartext, Stichtag), Versandtag, wer vorbereitet hat
 *   aussendung_empfaenger   Ereignis: je Partner das Ergebnis der Kanalwahl am Versandtag (Kanal, Ziel,
 *                           Begründung, Klärungsfall oder Ausschlussgrund). Das ist die Vorschau „1.000
 *                           Empfänger: 957 E-Mail, 38 Brief, 5 nicht zustellbar“ und bleibt als Nachweis
 *   aussendung_ereignis     Ereignis: freigegeben (mit Person) oder verworfen (mit Grund), je Aussendung einmal
 *   nachricht               Ereignis: die unveränderliche Momentaufnahme „was hat wer wohin bekommen“:
 *                           Partner, Kanal, Zieladresse, Betreff, fertiger Inhalt (HTML und Text), Fassung.
 *                           Entsteht mit der Freigabe; versendet wird sie erst danach (Zustellereignisse folgen)
 *
 * Alles nur anfügen: Eine falsche Aussendung wird verworfen und neu vorbereitet, nie geändert.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE aussendung (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                zweck              text        NOT NULL REFERENCES kommunikationszweck (schluessel),
                titel              text        NOT NULL CHECK (btrim(titel) <> ''),
                fassung_email_id   bigint      REFERENCES vorlage_fassung (id),
                fassung_brief_id   bigint      REFERENCES vorlage_fassung (id),
                auswahl_art        text        NOT NULL CHECK (auswahl_art IN ('gruppe', 'filter')),
                gruppe_id          bigint      REFERENCES gruppe (id),
                filter_id          bigint      REFERENCES gespeicherter_filter (id),
                auswahl_klartext   text        NOT NULL,
                stichtag           date        NOT NULL,
                versandtag         date        NOT NULL,
                vorbereitet_von    bigint      NOT NULL REFERENCES users (id),
                vorbereitet_am     timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT aussendung_auswahl CHECK ((auswahl_art = 'gruppe') = (gruppe_id IS NOT NULL)
                                                 AND (auswahl_art = 'filter') = (filter_id IS NOT NULL)),
                CONSTRAINT aussendung_mit_vorlage CHECK (fassung_email_id IS NOT NULL OR fassung_brief_id IS NOT NULL)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE aussendung_empfaenger (
                aussendung_id  bigint  NOT NULL REFERENCES aussendung (id),
                partner_id     bigint  NOT NULL REFERENCES partner (id),
                kanal          text    CHECK (kanal IN ('email', 'brief', 'portal')),
                ziel           text,
                begruendung    text    NOT NULL,
                klaerung       boolean NOT NULL,
                ausgeschlossen text,
                PRIMARY KEY (aussendung_id, partner_id),
                CONSTRAINT aussendung_empfaenger_kanal_oder_grund CHECK ((kanal IS NULL) = (ausgeschlossen IS NOT NULL))
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE aussendung_ereignis (
                aussendung_id bigint      PRIMARY KEY REFERENCES aussendung (id),
                ereignis      text        NOT NULL CHECK (ereignis IN ('freigegeben', 'verworfen')),
                durch         bigint      NOT NULL REFERENCES users (id),
                zeitpunkt     timestamptz NOT NULL DEFAULT now(),
                grund         text,
                CONSTRAINT aussendung_verworfen_begruendet CHECK (ereignis <> 'verworfen' OR btrim(coalesce(grund, '')) <> '')
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE nachricht (
                id                bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                aussendung_id     bigint      REFERENCES aussendung (id),
                partner_id        bigint      NOT NULL REFERENCES partner (id),
                zweck             text        NOT NULL REFERENCES kommunikationszweck (schluessel),
                kanal             text        NOT NULL CHECK (kanal IN ('email', 'brief')),
                ziel              text        NOT NULL CHECK (btrim(ziel) <> ''),
                vorlage_fassung_id bigint     NOT NULL REFERENCES vorlage_fassung (id),
                betreff           text        NOT NULL,
                inhalt_html       text,
                inhalt_text       text        NOT NULL,
                erzeugt_am        timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT nachricht_email_mit_html CHECK (kanal <> 'email' OR inhalt_html IS NOT NULL)
            )
        SQL);
        // Kommunikationsverlauf je Person (11.3)
        DB::statement('CREATE INDEX nachricht_partner_index ON nachricht (partner_id, id)');
        // je Aussendung höchstens eine Nachricht pro Partner; dient zugleich als Index für die Nachrichten einer Aussendung
        DB::statement('CREATE UNIQUE INDEX nachricht_aussendung_eindeutig ON nachricht (aussendung_id, partner_id) WHERE aussendung_id IS NOT NULL');

        // Nachrichten einer Aussendung nur nach ihrer Freigabe und nur an Empfänger mit diesem Kanal
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_nachricht_aussendung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.aussendung_id IS NULL THEN
                    RETURN NEW;
                END IF;
                IF NOT EXISTS (SELECT 1 FROM aussendung_ereignis WHERE aussendung_id = NEW.aussendung_id AND ereignis = 'freigegeben') THEN
                    RAISE EXCEPTION 'Nachrichten entstehen erst mit der Freigabe der Aussendung.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM aussendung_empfaenger
                                WHERE aussendung_id = NEW.aussendung_id AND partner_id = NEW.partner_id AND kanal = NEW.kanal) THEN
                    RAISE EXCEPTION 'Der Partner steht nicht mit diesem Kanal in der Empfängerliste.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM aussendung
                                WHERE id = NEW.aussendung_id AND zweck = NEW.zweck
                                  AND NEW.vorlage_fassung_id = CASE NEW.kanal WHEN 'email' THEN fassung_email_id ELSE fassung_brief_id END) THEN
                    RAISE EXCEPTION 'Zweck und Vorlagenfassung der Nachricht müssen zur Aussendung passen.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER nachricht_aussendung_pruefen BEFORE INSERT ON nachricht
                FOR EACH ROW EXECUTE FUNCTION pruefe_nachricht_aussendung();

            -- Die Vorlagenfassung je Kanal gehört zum Zweck der Aussendung und zu genau diesem Kanal
            CREATE FUNCTION pruefe_aussendung_vorlage() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.fassung_email_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM vorlage_fassung f JOIN vorlage v ON v.id = f.vorlage_id
                     WHERE f.id = NEW.fassung_email_id AND v.zweck = NEW.zweck AND v.kanal = 'email') THEN
                    RAISE EXCEPTION 'Die E-Mail-Vorlage passt nicht zu Zweck und Kanal der Aussendung.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.fassung_brief_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM vorlage_fassung f JOIN vorlage v ON v.id = f.vorlage_id
                     WHERE f.id = NEW.fassung_brief_id AND v.zweck = NEW.zweck AND v.kanal = 'brief') THEN
                    RAISE EXCEPTION 'Die Briefvorlage passt nicht zu Zweck und Kanal der Aussendung.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER aussendung_vorlage_pruefen BEFORE INSERT ON aussendung
                FOR EACH ROW EXECUTE FUNCTION pruefe_aussendung_vorlage();
        SQL);

        Protokoll::fuehren('aussendung');
        Protokoll::fuehren('aussendung_empfaenger', 'aussendung_id');
        Protokoll::fuehren('aussendung_ereignis', 'aussendung_id');
        Protokoll::fuehren('nachricht');
        Rechte::anfuegen('aussendung', 'aussendung_empfaenger', 'aussendung_ereignis', 'nachricht');
    }
};

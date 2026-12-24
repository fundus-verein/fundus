<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Erteilung eines SEPA-Mandats und Vorabankündigung korrigieren (Fachkonzept 8.2, 8.3; 27.11.2026): Wer ein
 * falsches Erteilungsdatum, einen falschen Erteilungsweg oder ein falsches Datum bzw. einen falschen Weg der
 * Ankündigung erfasst hat, korrigiert das mit Begründung. Jede Korrektur ist eine eigene, unveränderliche Zeile.
 *
 *   sepa_mandat_aenderung        Korrektur von Erteilungsdatum und -weg: alter und neuer Wert, Begründung, wer, wann.
 *                                Der Anker sepa_mandat trägt danach den neuen Wert, damit Verfall, Lastschriftlauf und
 *                                Vereinbarungen ihn wie bisher lesen. Der Trigger sepa_mandat_schuetzen lässt diese
 *                                zwei Spalten nur zusammen mit einer Korrekturzeile derselben Transaktion ändern; der
 *                                Rest des Ankers bleibt unveränderlich. Schon erzeugte Lastschriftpositionen behalten
 *                                ihr Erteilungsdatum (Momentaufnahme mandat_erteilt_am).
 *   vorabankuendigung_aenderung  Korrektur von Datum, Weg und Ziel einer Vorabankündigung. Die Ankündigung selbst ist ein
 *                                unveränderliches Ereignis und bleibt, wie sie vermerkt wurde; es gilt die jüngste Korrektur.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE sepa_mandat_aenderung (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                sepa_mandat_id     bigint      NOT NULL REFERENCES sepa_mandat (id),
                erteilt_am_alt     date        NOT NULL,
                erteilt_am         date        NOT NULL,
                erteilungsweg_alt  text        NOT NULL CHECK (erteilungsweg_alt IN ('papier', 'online')),
                erteilungsweg      text        NOT NULL CHECK (erteilungsweg IN ('papier', 'online')),
                begruendung        text        NOT NULL CHECK (btrim(begruendung) <> ''),
                geaendert_von      bigint      NOT NULL REFERENCES users (id),
                geaendert_am       timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT sepa_mandat_aenderung_etwas CHECK (erteilt_am <> erteilt_am_alt OR erteilungsweg <> erteilungsweg_alt)
            )
        SQL);
        DB::statement("COMMENT ON TABLE sepa_mandat_aenderung IS 'Lastschrift: Korrektur von Erteilungsdatum und -weg eines SEPA-Mandats mit Begründung (Fachkonzept 8.2)'");
        DB::statement('CREATE INDEX sepa_mandat_aenderung_mandat_index ON sepa_mandat_aenderung (sepa_mandat_id)');

        DB::statement(<<<'SQL'
            CREATE TABLE vorabankuendigung_aenderung (
                id                   bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                vorabankuendigung_id bigint      NOT NULL REFERENCES vorabankuendigung (id),
                angekuendigt_am      date        NOT NULL,
                kanal                text        NOT NULL CHECK (kanal IN ('email', 'brief', 'portal', 'anders')),
                ziel                 text        CHECK (btrim(ziel) <> ''),
                begruendung          text        NOT NULL CHECK (btrim(begruendung) <> ''),
                geaendert_von        bigint      NOT NULL REFERENCES users (id),
                geaendert_am         timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT vorabankuendigung_aenderung_ziel_ausser_portal CHECK ((kanal = 'portal') = (ziel IS NULL))
            )
        SQL);
        DB::statement("COMMENT ON TABLE vorabankuendigung_aenderung IS 'Lastschrift: Korrektur von Datum und Weg einer Vorabankündigung mit Begründung; es gilt die jüngste (Fachkonzept 8.3)'");
        DB::statement('CREATE INDEX vorabankuendigung_aenderung_ankuendigung_index ON vorabankuendigung_aenderung (vorabankuendigung_id)');

        DB::unprepared(<<<'SQL'
            -- Wie vorabankuendigung_vor_dem_termin: angekündigt wird vor dem Einzug, und nicht in der Zukunft
            CREATE FUNCTION vorabankuendigung_aenderung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_termin date;
            BEGIN
                SELECT termin INTO v_termin FROM vorabankuendigung WHERE id = NEW.vorabankuendigung_id;
                IF NEW.angekuendigt_am > v_termin THEN
                    RAISE EXCEPTION 'Die Ankündigung muss vor dem Einzug am % liegen.', to_char(v_termin, 'DD.MM.YYYY')
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.angekuendigt_am > (NEW.geaendert_am AT TIME ZONE 'Europe/Berlin')::date THEN
                    RAISE EXCEPTION 'Eine Ankündigung liegt nicht in der Zukunft.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER vorabankuendigung_aenderung_pruefen BEFORE INSERT ON vorabankuendigung_aenderung
                FOR EACH ROW EXECUTE FUNCTION vorabankuendigung_aenderung_pruefen();

            -- Die Korrekturzeile muss zum Anker passen: alter Wert = heutiger Wert, nicht in der Zukunft
            CREATE FUNCTION sepa_mandat_aenderung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                m sepa_mandat;
            BEGIN
                SELECT * INTO m FROM sepa_mandat WHERE id = NEW.sepa_mandat_id;
                IF m.erteilt_am <> NEW.erteilt_am_alt OR m.erteilungsweg <> NEW.erteilungsweg_alt THEN
                    RAISE EXCEPTION 'Mandat %: Die Korrektur geht von anderen Werten aus, als gespeichert sind.', m.mandatsreferenz
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.erteilt_am > (NEW.geaendert_am AT TIME ZONE 'Europe/Berlin')::date THEN
                    RAISE EXCEPTION 'Mandat %: Ein Mandat ist nicht in der Zukunft erteilt.', m.mandatsreferenz USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER sepa_mandat_aenderung_pruefen BEFORE INSERT ON sepa_mandat_aenderung
                FOR EACH ROW EXECUTE FUNCTION sepa_mandat_aenderung_pruefen();

            -- Der Anker bleibt unveränderlich bis auf das einmal nachgereichte Dokument und Erteilungsdatum und -weg, wenn
            -- in derselben Transaktion eine passende Korrekturzeile entstand (now() ist der Beginn der Transaktion).
            -- Danach gelten dieselben Regeln wie beim Anlegen: kein Zustand und keine Vereinbarung vor der Erteilung.
            CREATE OR REPLACE FUNCTION sepa_mandat_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF (to_jsonb(NEW) - 'dokument_id' - 'erteilt_am' - 'erteilungsweg') IS DISTINCT FROM (to_jsonb(OLD) - 'dokument_id' - 'erteilt_am' - 'erteilungsweg')
                   OR (OLD.dokument_id IS NOT NULL AND NEW.dokument_id IS DISTINCT FROM OLD.dokument_id) THEN
                    RAISE EXCEPTION 'Ein SEPA-Mandat ändert sich nie (Referenz %). Ein anderer Kontoinhaber braucht ein neues Mandat; nur der Scan darf einmal nachgereicht werden.', OLD.mandatsreferenz
                        USING ERRCODE = 'check_violation';
                END IF;
                IF (NEW.erteilt_am, NEW.erteilungsweg) IS DISTINCT FROM (OLD.erteilt_am, OLD.erteilungsweg) THEN
                    IF NOT EXISTS (SELECT 1 FROM sepa_mandat_aenderung a
                                    WHERE a.sepa_mandat_id = OLD.id AND a.geaendert_am = now()
                                      AND a.erteilt_am_alt = OLD.erteilt_am AND a.erteilungsweg_alt = OLD.erteilungsweg
                                      AND a.erteilt_am = NEW.erteilt_am AND a.erteilungsweg = NEW.erteilungsweg) THEN
                        RAISE EXCEPTION 'Mandat %: Erteilungsdatum und -weg ändern sich nur mit einer begründeten Korrektur.', OLD.mandatsreferenz
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF EXISTS (SELECT 1 FROM sepa_mandat_zustand z WHERE z.sepa_mandat_id = OLD.id AND lower(z.gueltig) < NEW.erteilt_am) THEN
                        RAISE EXCEPTION 'Mandat %: Es gilt schon vor dem %. Das Erteilungsdatum kann nicht danach liegen.', OLD.mandatsreferenz, to_char(NEW.erteilt_am, 'DD.MM.YYYY')
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF EXISTS (SELECT 1 FROM beitragsvereinbarung_zustand v WHERE v.sepa_mandat_id = OLD.id AND lower(v.gueltig) < NEW.erteilt_am) THEN
                        RAISE EXCEPTION 'Mandat %: Eine Beitragsvereinbarung nutzt es schon vor dem %.', OLD.mandatsreferenz, to_char(NEW.erteilt_am, 'DD.MM.YYYY')
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);

        foreach (['sepa_mandat_aenderung', 'vorabankuendigung_aenderung'] as $tabelle) {
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
            Protokoll::fuehren($tabelle);
            Rechte::anfuegen($tabelle);
        }
        DB::statement('GRANT UPDATE (erteilt_am, erteilungsweg) ON sepa_mandat TO '.Rechte::ANWENDUNG);
    }
};

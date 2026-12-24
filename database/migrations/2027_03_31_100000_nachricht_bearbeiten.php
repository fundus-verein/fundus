<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Briefe und E-Mails vor dem Versand einzeln bearbeiten (Fachkonzept 11.3; 25.11.2026, E-48).
 *
 *   nachricht.quelltext       der Text als Markdown mit eingesetzten Werten, Ausgangspunkt beim Bearbeiten.
 *                             Ältere Nachrichten haben keinen; dann dient inhalt_text.
 *   nachricht                 Betreff und Inhalt dürfen sich ändern, solange die Nachricht offen im Ausgang liegt.
 *                             Danach ist sie unveränderlich wie bisher. Frühere Fassungen hält das Änderungsprotokoll.
 *   nachricht_bearbeitung     Ereignis: wer wann bearbeitet hat (für die Freigabe durch eine zweite Person). Jede
 *                             Änderung am Inhalt braucht in derselben Transaktion diesen Eintrag.
 *   aussendung_empfaenger.eigener_betreff, .eigener_text
 *                             eigener Text für einen Empfänger, änderbar bis zur Entscheidung über die Aussendung.
 *   vorabankuendigung.nachricht
 *                             bleibt leer, wenn eine Nachricht verknüpft ist: Nachweis ist dann allein deren Wortlaut.
 *
 * Mahnungen und Vorabankündigungen liegen jetzt auch im Ausgang. Wird eine dort verworfen, darf dieselbe Stufe bzw.
 * derselbe Lauf neu ankündigen; darum prüfen Trigger statt der eindeutigen Schlüssel, und Verworfenes zählt nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE nachricht ADD COLUMN quelltext text;

            CREATE TABLE nachricht_bearbeitung (
                id             bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nachricht_id   bigint      NOT NULL REFERENCES nachricht_ausgang (nachricht_id),
                bearbeitet_von bigint      NOT NULL REFERENCES users (id),
                bearbeitet_am  timestamptz NOT NULL DEFAULT now(),
                grund          text        CHECK (btrim(grund) <> '')
            );
            COMMENT ON TABLE nachricht_bearbeitung IS 'Kommunikation: wer eine Nachricht im Ausgang wann bearbeitet hat';
            CREATE INDEX nachricht_bearbeitung_nachricht_index ON nachricht_bearbeitung (nachricht_id);
            CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON nachricht_bearbeitung
                FOR EACH ROW EXECUTE FUNCTION unveraenderlich();

            CREATE FUNCTION nachricht_verworfen(p_nachricht bigint) RETURNS boolean
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT EXISTS (SELECT 1 FROM nachricht_ausgang a WHERE a.nachricht_id = p_nachricht AND a.entscheidung = 'verworfen')
            $$;

            -- Der Inhalt ändert sich nur im Ausgang vor der Entscheidung und nie ohne Vermerk, wer es war
            CREATE FUNCTION pruefe_nachricht_bearbeiten() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_erlaubt text[] := ARRAY['betreff', 'inhalt_html', 'inhalt_text', 'inhalt_satz', 'quelltext'];
            BEGIN
                IF to_jsonb(NEW) - v_erlaubt IS DISTINCT FROM to_jsonb(OLD) - v_erlaubt THEN
                    RAISE EXCEPTION 'An einer Nachricht ändern sich nur Betreff und Inhalt.' USING ERRCODE = 'check_violation';
                END IF;
                -- Sperrt gegen eine gleichzeitige Freigabe
                PERFORM 1 FROM nachricht_ausgang WHERE nachricht_id = OLD.id AND entschieden_am IS NULL FOR SHARE;
                IF NOT FOUND THEN
                    RAISE EXCEPTION 'Die Nachricht liegt nicht (mehr) offen im Ausgang und bleibt unverändert.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM nachricht_bearbeitung WHERE nachricht_id = OLD.id AND bearbeitet_am = now()) THEN
                    RAISE EXCEPTION 'Eine Bearbeitung braucht den Vermerk, wer sie vorgenommen hat.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER nachricht_bearbeiten_pruefen BEFORE UPDATE ON nachricht
                FOR EACH ROW EXECUTE FUNCTION pruefe_nachricht_bearbeiten();
            CREATE TRIGGER unveraenderlich BEFORE DELETE ON nachricht
                FOR EACH ROW EXECUTE FUNCTION unveraenderlich();

            -- Eigener Text je Empfänger einer Aussendung
            ALTER TABLE aussendung_empfaenger
                ADD COLUMN eigener_betreff text CHECK (btrim(eigener_betreff) <> ''),
                ADD COLUMN eigener_text    text CHECK (btrim(eigener_text) <> ''),
                ADD CONSTRAINT aussendung_empfaenger_eigener_text CHECK (
                    (eigener_betreff IS NULL) = (eigener_text IS NULL)
                    AND (eigener_text IS NULL OR kanal IN ('email', 'brief')));
            CREATE FUNCTION pruefe_aussendung_empfaenger_text() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_erlaubt text[] := ARRAY['eigener_betreff', 'eigener_text'];
            BEGIN
                IF to_jsonb(NEW) - v_erlaubt IS DISTINCT FROM to_jsonb(OLD) - v_erlaubt THEN
                    RAISE EXCEPTION 'An einem Empfänger ändert sich nur der eigene Text.' USING ERRCODE = 'check_violation';
                END IF;
                PERFORM 1 FROM aussendung WHERE id = OLD.aussendung_id AND entschieden_am IS NULL FOR SHARE;
                IF NOT FOUND THEN
                    RAISE EXCEPTION 'Die Aussendung ist schon entschieden, der Text bleibt unverändert.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER aussendung_empfaenger_text_pruefen BEFORE UPDATE ON aussendung_empfaenger
                FOR EACH ROW EXECUTE FUNCTION pruefe_aussendung_empfaenger_text();
            CREATE TRIGGER unveraenderlich BEFORE DELETE ON aussendung_empfaenger
                FOR EACH ROW EXECUTE FUNCTION unveraenderlich();

            -- Vorabankündigung: der Wortlaut steht an der Nachricht; ohne Nachricht bleibt die Momentaufnahme Pflicht
            ALTER TABLE vorabankuendigung ALTER COLUMN nachricht DROP NOT NULL,
                ADD CONSTRAINT vorabankuendigung_mit_wortlaut CHECK (nachricht IS NOT NULL OR nachricht_id IS NOT NULL),
                DROP CONSTRAINT vorabankuendigung_einmal_je_lauf_und_mandat;
            CREATE INDEX vorabankuendigung_lauf_mandat_index ON vorabankuendigung (lastschriftlauf_id, sepa_mandat_id);
            CREATE FUNCTION pruefe_vorabankuendigung_einmal() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.lastschriftlauf_id IS NULL THEN
                    RETURN NEW;
                END IF;
                PERFORM pg_advisory_xact_lock(hashtext('vorabankuendigung'), NEW.sepa_mandat_id::int);
                IF EXISTS (SELECT 1 FROM vorabankuendigung v
                            WHERE v.lastschriftlauf_id = NEW.lastschriftlauf_id AND v.sepa_mandat_id = NEW.sepa_mandat_id
                              AND (v.nachricht_id IS NULL OR NOT nachricht_verworfen(v.nachricht_id))) THEN
                    RAISE EXCEPTION 'Für dieses Mandat gibt es in diesem Lauf schon eine Vorabankündigung (vorabankuendigung_einmal_je_lauf_und_mandat).'
                        USING ERRCODE = 'unique_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER vorabankuendigung_einmal BEFORE INSERT ON vorabankuendigung
                FOR EACH ROW EXECUTE FUNCTION pruefe_vorabankuendigung_einmal();

            ALTER TABLE mahnung_forderung DROP CONSTRAINT mahnung_forderung_einmal_je_stufe;
            CREATE INDEX mahnung_forderung_forderung_index ON mahnung_forderung (forderung_id, reihenfolge);
            CREATE FUNCTION pruefe_mahnung_forderung_einmal() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('mahnung_forderung'), NEW.forderung_id::int);
                IF EXISTS (SELECT 1 FROM mahnung_forderung mf JOIN mahnung m ON m.id = mf.mahnung_id
                            WHERE mf.forderung_id = NEW.forderung_id AND mf.reihenfolge = NEW.reihenfolge
                              AND (m.nachricht_id IS NULL OR NOT nachricht_verworfen(m.nachricht_id))) THEN
                    RAISE EXCEPTION 'Die Forderung % ist in dieser Stufe schon gemahnt (mahnung_forderung_einmal_je_stufe).', NEW.forderung_id
                        USING ERRCODE = 'unique_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER mahnung_forderung_einmal BEFORE INSERT ON mahnung_forderung
                FOR EACH ROW EXECUTE FUNCTION pruefe_mahnung_forderung_einmal();
        SQL);

        Protokoll::fuehren('nachricht_bearbeitung');
        Rechte::anfuegen('nachricht_bearbeitung');
        DB::statement('GRANT EXECUTE ON FUNCTION nachricht_verworfen(bigint) TO '.Rechte::ANWENDUNG);
        DB::statement('GRANT UPDATE (betreff, inhalt_html, inhalt_text, inhalt_satz, quelltext) ON TABLE fundus.nachricht TO '.Rechte::ANWENDUNG);
        DB::statement('GRANT UPDATE (eigener_betreff, eigener_text) ON TABLE fundus.aussendung_empfaenger TO '.Rechte::ANWENDUNG);
    }
};

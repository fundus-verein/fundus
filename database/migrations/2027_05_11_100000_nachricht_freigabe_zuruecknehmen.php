<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Freigabe eines Briefs zurücknehmen (Fachkonzept 11.3; 28.12.2026, E-57).
 *
 *   nachricht_ruecknahme   Ereignis: die Freigabe eines noch nicht gedruckten Briefs wurde zurückgenommen, mit der
 *                          Freigabe davor (wer, wann). Der Brief liegt danach wieder offen im Ausgang und lässt sich
 *                          dort bearbeiten, freigeben oder verwerfen wie jede wartende Nachricht.
 *   nachricht_ausgang      Die Entscheidung bleibt einmal setzbar (E-37). Einzige Ausnahme: Eine Freigabe lässt sich
 *                          leeren, wenn dieselbe Transaktion die Rücknahme vermerkt.
 *
 * Hart in der Datenbank: nur Briefe (eine freigegebene Mail kann schon unterwegs sein), nur ohne gültigen Briefstapel,
 * nie ein Verwerfen. Dass der Stapel davor nicht gedruckt war, prüft der Dienst (Freigaberuecknahme).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE nachricht_ruecknahme (
                id                  bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nachricht_id        bigint      NOT NULL REFERENCES nachricht_ausgang (nachricht_id),
                freigegeben_am      timestamptz NOT NULL,
                freigegeben_von     bigint      NOT NULL REFERENCES users (id),
                zurueckgenommen_am  timestamptz NOT NULL DEFAULT now(),
                zurueckgenommen_von bigint      NOT NULL REFERENCES users (id),
                grund               text        CHECK (btrim(grund) <> '')
            );
            COMMENT ON TABLE nachricht_ruecknahme IS 'Kommunikation: zurückgenommene Freigabe eines noch nicht gedruckten Briefs';
            CREATE INDEX nachricht_ruecknahme_nachricht_index ON nachricht_ruecknahme (nachricht_id);
            CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON nachricht_ruecknahme
                FOR EACH ROW EXECUTE FUNCTION unveraenderlich();

            CREATE FUNCTION pruefe_nachricht_ausgang_ruecknahme() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_erlaubt text[] := ARRAY['entschieden_am', 'entschieden_von', 'entscheidung', 'entscheidungsgrund'];
            BEGIN
                IF to_jsonb(NEW) - v_erlaubt IS DISTINCT FROM to_jsonb(OLD) - v_erlaubt THEN
                    RAISE EXCEPTION 'Beim Zurücknehmen der Freigabe ändert sich nur die Entscheidung.' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.entscheidung IS DISTINCT FROM 'freigegeben' THEN
                    RAISE EXCEPTION 'Zurücknehmen lässt sich nur eine Freigabe.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM nachricht n WHERE n.id = OLD.nachricht_id AND n.kanal = 'brief') THEN
                    RAISE EXCEPTION 'Nur die Freigabe eines Briefs lässt sich zurücknehmen.' USING ERRCODE = 'check_violation';
                END IF;
                -- Dieselbe Sperre wie beim Stapeln (pruefe_briefstapel_brief): nie zugleich stapeln und zurücknehmen
                PERFORM pg_advisory_xact_lock(hashtext('briefstapel_brief'), OLD.nachricht_id::int);
                IF nachricht_gestapelt(OLD.nachricht_id) THEN
                    RAISE EXCEPTION 'Der Brief steht in einem gültigen Briefstapel.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM nachricht_ruecknahme r
                                WHERE r.nachricht_id = OLD.nachricht_id AND r.zurueckgenommen_am = now()
                                  AND r.freigegeben_am = OLD.entschieden_am AND r.freigegeben_von = OLD.entschieden_von) THEN
                    RAISE EXCEPTION 'Eine zurückgenommene Freigabe braucht den Vermerk, wer sie zurückgenommen hat.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            -- Einmal setzbar wie bisher (Abschluss::gruppen), außer beim Leeren einer Entscheidung: Das prüft die Rücknahme
            DROP TRIGGER einmal_setzen ON nachricht_ausgang;
            CREATE TRIGGER einmal_setzen BEFORE UPDATE ON nachricht_ausgang
                FOR EACH ROW WHEN (OLD.entschieden_am IS NULL OR NEW.entschieden_am IS NOT NULL)
                EXECUTE FUNCTION einmal_setzen_gruppen('erinnert_am', 'entschieden_am,entschieden_von,entscheidung,entscheidungsgrund');
            CREATE TRIGGER nachricht_ausgang_ruecknahme_pruefen BEFORE UPDATE ON nachricht_ausgang
                FOR EACH ROW WHEN (OLD.entschieden_am IS NOT NULL AND NEW.entschieden_am IS NULL)
                EXECUTE FUNCTION pruefe_nachricht_ausgang_ruecknahme();
        SQL);

        Protokoll::fuehren('nachricht_ruecknahme');
        Rechte::anfuegen('nachricht_ruecknahme');
    }
};

<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Änderung der Bankverbindung des Vereins mit Vier-Augen-Prinzip (Fachkonzept 4.2, 4.3, I63, I64):
 * IBAN, BIC und Bank eines Geldkontos ändern sich nur über einen Antrag, den eine zweite Person
 * umsetzt. Ist die Freigabe „bankverbindung_verein“ abgeschaltet, gilt die Änderung sofort und
 * steht als „ohne Zweitfreigabe“ hier für die Nachkontrolle. Aufbau wie parameter_antrag.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE geldkonto_antrag (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                geldkonto_id       bigint      NOT NULL REFERENCES geldkonto (id),
                ab                 date        NOT NULL,      -- erster Tag der neuen Bankverbindung
                iban               text        CHECK (iban ~ '^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$'),
                bic                text,
                bank               text,
                kommentar          text,
                status             text        NOT NULL CHECK (status IN ('beantragt', 'umgesetzt', 'abgelehnt', 'zurueckgezogen')),
                beantragt_von      bigint      NOT NULL REFERENCES users (id),
                beantragt_am       timestamptz NOT NULL DEFAULT now(),
                entschieden_von    bigint      REFERENCES users (id),
                entschieden_am     timestamptz,
                ablehnungsgrund    text,
                ohne_zweitfreigabe boolean     NOT NULL DEFAULT false,
                -- I63: wer beantragt, entscheidet nicht selbst
                CONSTRAINT geldkonto_antrag_vier_augen CHECK (entschieden_von IS DISTINCT FROM beantragt_von),
                CONSTRAINT geldkonto_antrag_entscheidung CHECK (
                    (status IN ('beantragt', 'zurueckgezogen') AND entschieden_von IS NULL AND NOT ohne_zweitfreigabe)
                    OR (status = 'umgesetzt' AND ohne_zweitfreigabe AND entschieden_von IS NULL)
                    OR (status IN ('umgesetzt', 'abgelehnt') AND NOT ohne_zweitfreigabe AND entschieden_von IS NOT NULL AND entschieden_am IS NOT NULL)),
                CONSTRAINT geldkonto_antrag_ablehnung_begruendet CHECK (status <> 'abgelehnt' OR nullif(trim(ablehnungsgrund), '') IS NOT NULL)
            )
        SQL);

        // Je Konto höchstens ein offener Antrag
        DB::statement("CREATE UNIQUE INDEX geldkonto_antrag_ein_offener ON geldkonto_antrag (geldkonto_id) WHERE status = 'beantragt'");

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION geldkonto_antrag_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Ein Antrag zur Bankverbindung wird nicht gelöscht, sondern zurückgezogen oder abgelehnt.'
                        USING ERRCODE = 'check_violation';
                END IF;
                IF (NEW.geldkonto_id, NEW.ab, NEW.iban, NEW.bic, NEW.bank, NEW.kommentar, NEW.beantragt_von, NEW.beantragt_am, NEW.ohne_zweitfreigabe)
                   IS DISTINCT FROM
                   (OLD.geldkonto_id, OLD.ab, OLD.iban, OLD.bic, OLD.bank, OLD.kommentar, OLD.beantragt_von, OLD.beantragt_am, OLD.ohne_zweitfreigabe) THEN
                    RAISE EXCEPTION 'Ein Antrag zur Bankverbindung lässt sich nicht umschreiben; bitte zurückziehen und neu beantragen.'
                        USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.status <> 'beantragt' THEN
                    RAISE EXCEPTION 'Der Antrag ist abgeschlossen (%).', OLD.status USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER geldkonto_antrag_schuetzen
                BEFORE UPDATE OR DELETE ON geldkonto_antrag
                FOR EACH ROW EXECUTE FUNCTION geldkonto_antrag_schuetzen();
        SQL);

        Protokoll::fuehren('geldkonto_antrag');
        Rechte::schreiben('geldkonto_antrag');
    }
};

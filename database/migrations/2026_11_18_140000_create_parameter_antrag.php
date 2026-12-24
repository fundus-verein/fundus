<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Änderungsanträge für finanzielle Vereinsparameter (Fachkonzept 5.12 Regel 8, I63, I64).
 *
 * Ein finanzieller Parameter (parameter_definition.finanziell) wird nicht sofort geändert, solange
 * der Verein die Freigabe „finanzielle Parameter“ verlangt. Die Änderung wartet hier, bis eine
 * zweite, andere Person sie umsetzt oder ablehnt. Erst beim Umsetzen entsteht der neue Stand in
 * parameter_wert.
 *
 * Ist die Freigabe abgeschaltet, gilt die Änderung sofort. Sie steht trotzdem hier, als
 * „umgesetzt“ und „ohne Zweitfreigabe“, damit die Nachkontrolle (I64) sie findet.
 *
 * Die Datenbank sichert:
 *  - umsetzen oder ablehnen nie durch die Person, die beantragt hat (I63);
 *  - ein Antrag ändert sich nur einmal, von „beantragt“ zu einem Ende; Inhalt bleibt, wie er war;
 *  - je Parameter höchstens ein offener Antrag, damit sich zwei Anträge nicht überholen.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE parameter_antrag (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                schluessel         text        NOT NULL REFERENCES parameter_definition (schluessel),
                ab                 date        NOT NULL,      -- erster Tag des neuen Werts
                wert               jsonb       NOT NULL,
                grundlage          text,
                kommentar          text,
                folge              text        CHECK (folge IN ('erhalten', 'ersetzen')),  -- spätere Werte (Fachkonzept 5.3), NULL = es gab keine
                status             text        NOT NULL CHECK (status IN ('beantragt', 'umgesetzt', 'abgelehnt', 'zurueckgezogen')),
                beantragt_von      bigint      NOT NULL REFERENCES users (id),
                beantragt_am       timestamptz NOT NULL DEFAULT now(),
                entschieden_von    bigint      REFERENCES users (id),
                entschieden_am     timestamptz,
                ablehnungsgrund    text,
                ohne_zweitfreigabe boolean     NOT NULL DEFAULT false,
                -- I63: wer beantragt, entscheidet nicht selbst
                CONSTRAINT parameter_antrag_vier_augen CHECK (entschieden_von IS DISTINCT FROM beantragt_von),
                -- Entschieden heißt: jemand anderes hat umgesetzt oder abgelehnt. Ohne Zweitfreigabe
                -- (I64) ist der Antrag gleich umgesetzt, ohne zweite Person.
                CONSTRAINT parameter_antrag_entscheidung CHECK (
                    (status IN ('beantragt', 'zurueckgezogen') AND entschieden_von IS NULL AND NOT ohne_zweitfreigabe)
                    OR (status = 'umgesetzt' AND ohne_zweitfreigabe AND entschieden_von IS NULL)
                    OR (status IN ('umgesetzt', 'abgelehnt') AND NOT ohne_zweitfreigabe AND entschieden_von IS NOT NULL AND entschieden_am IS NOT NULL)),
                CONSTRAINT parameter_antrag_ablehnung_begruendet CHECK (status <> 'abgelehnt' OR nullif(trim(ablehnungsgrund), '') IS NOT NULL)
            )
        SQL);

        // Je Parameter höchstens ein offener Antrag
        DB::statement("CREATE UNIQUE INDEX parameter_antrag_ein_offener ON parameter_antrag (schluessel) WHERE status = 'beantragt'");

        DB::statement(<<<'SQL'
            CREATE FUNCTION parameter_antrag_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
              IF TG_OP = 'DELETE' THEN
                RAISE EXCEPTION 'Ein Parameterantrag wird nicht gelöscht, sondern zurückgezogen oder abgelehnt.'
                  USING ERRCODE = 'check_violation';
              END IF;
              IF (NEW.schluessel, NEW.ab, NEW.wert, NEW.grundlage, NEW.kommentar, NEW.folge, NEW.beantragt_von, NEW.beantragt_am, NEW.ohne_zweitfreigabe)
                 IS DISTINCT FROM
                 (OLD.schluessel, OLD.ab, OLD.wert, OLD.grundlage, OLD.kommentar, OLD.folge, OLD.beantragt_von, OLD.beantragt_am, OLD.ohne_zweitfreigabe) THEN
                RAISE EXCEPTION 'Ein Parameterantrag lässt sich nicht umschreiben; bitte zurückziehen und neu beantragen.'
                  USING ERRCODE = 'check_violation';
              END IF;
              IF OLD.status <> 'beantragt' THEN
                RAISE EXCEPTION 'Der Parameterantrag ist abgeschlossen (%).', OLD.status USING ERRCODE = 'check_violation';
              END IF;
              RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER parameter_antrag_schuetzen BEFORE UPDATE OR DELETE ON parameter_antrag
                       FOR EACH ROW EXECUTE FUNCTION parameter_antrag_schuetzen()');

        Protokoll::fuehren('parameter_antrag');
        Rechte::schreiben('parameter_antrag');
    }
};

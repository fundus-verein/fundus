<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rechtematrix änderbar (Fachkonzept 4.3, 5.12 „Rollen und Rechte“): Der Verein ändert die Rechte einer Rolle ab
 * einem Tag. Wie bei Rollenvergabe und Beitragssätzen beantragt eine Person, eine zweite setzt um (I63); ist die
 * Freigabe „Rollenvergabe“ aus, gilt die Änderung sofort und steht für die Nachkontrolle (I64). Wer Rechte für eine
 * eigene Rolle erweitert, braucht immer eine zweite Person (I65), außer in der Einrichtung (E-38).
 *
 *   rolle_recht            bekommt eine Spalte id, damit die Zeitreihe (App\Support\Gueltigkeit\Zeitreihe) sie
 *                          fortschreiben und beenden kann; die Anwendung darf sie jetzt schreiben.
 *   rolle                  bekommt das Kennzeichen eigene: Rollen, die der Verein selbst anlegt (z. B. „Festausschuss“).
 *                          Die Anwendung darf nur solche anlegen und nur deren Bezeichnung und Beschreibung ändern;
 *                          die festen Rollen aus 4.1 bleiben Sache der Migrationen (Trigger eigene_rollen).
 *   rolle_recht_aenderung  Antrag: Rolle, ab, Rechte dazu und weg, Begründung; Entscheidung als einmal setzbare
 *                          Abschluss-Spalten (E-37).
 *
 * Die Leitplanken (Prüfrollen nur lesend, Administrator und Betreiber ohne Fachdaten) prüft weiter der Trigger
 * pruefe_rollenrecht an rolle_recht; I65 prüft der Trigger hier beim Anlegen des Antrags.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE rolle ADD COLUMN eigene boolean NOT NULL DEFAULT false');
        // Eigene Rollen haben keinen Prüfungszeitraum: der hängt an fest eingebauten Regeln (I62, 10.14)
        DB::statement('ALTER TABLE rolle ADD CONSTRAINT rolle_eigene_ohne_bezugszeitraum CHECK (NOT (eigene AND mit_bezugszeitraum))');
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION rolle_eigene_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF current_user = 'fundus_app' AND ((TG_OP = 'INSERT' AND NOT NEW.eigene) OR (TG_OP = 'UPDATE' AND NOT OLD.eigene)) THEN
                    RAISE EXCEPTION 'Die festen Rollen (Fachkonzept 4.1) ändert nur ein Update von Fundus, nicht die Anwendung.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER eigene_rollen BEFORE INSERT OR UPDATE ON rolle FOR EACH ROW EXECUTE FUNCTION rolle_eigene_schuetzen();
        SQL);
        DB::statement('GRANT INSERT, UPDATE (bezeichnung, beschreibung) ON TABLE fundus.rolle TO '.Rechte::ANWENDUNG);

        DB::statement('ALTER TABLE rolle_recht ADD COLUMN id bigint GENERATED ALWAYS AS IDENTITY');
        DB::statement('ALTER TABLE rolle_recht ADD CONSTRAINT rolle_recht_id UNIQUE (id)');
        Rechte::schreiben('rolle_recht');

        DB::statement(<<<'SQL'
            CREATE TABLE rolle_recht_aenderung (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                rolle              text        NOT NULL REFERENCES rolle (schluessel),
                ab                 date        NOT NULL,
                erteilen           text[]      NOT NULL DEFAULT '{}',
                entziehen          text[]      NOT NULL DEFAULT '{}',
                begruendung        text        NOT NULL CHECK (btrim(begruendung) <> ''),
                beantragt_von      bigint      NOT NULL REFERENCES users (id),
                beantragt_am       timestamptz NOT NULL DEFAULT now(),
                ohne_zweitfreigabe boolean     NOT NULL DEFAULT false,
                in_einrichtung     boolean     NOT NULL DEFAULT false,
                entschieden_am     timestamptz,
                entscheidung       text        CHECK (entscheidung IN ('umgesetzt', 'abgelehnt', 'zurueckgezogen')),
                entschieden_von    bigint      REFERENCES users (id),
                ablehnungsgrund    text,
                CONSTRAINT rolle_recht_aenderung_etwas CHECK (cardinality(erteilen) + cardinality(entziehen) > 0),
                CONSTRAINT rolle_recht_aenderung_eindeutig CHECK (NOT (erteilen && entziehen)),
                CONSTRAINT rolle_recht_aenderung_vier_augen CHECK (entschieden_von IS DISTINCT FROM beantragt_von),
                CONSTRAINT rolle_recht_aenderung_einrichtung CHECK (NOT in_einrichtung OR ohne_zweitfreigabe),
                CONSTRAINT rolle_recht_aenderung_entscheidung CHECK (
                    (entschieden_am IS NULL AND entscheidung IS NULL AND entschieden_von IS NULL AND NOT ohne_zweitfreigabe)
                    OR (entscheidung = 'umgesetzt' AND ohne_zweitfreigabe AND entschieden_von IS NULL AND entschieden_am IS NOT NULL)
                    OR (entscheidung IN ('umgesetzt', 'abgelehnt') AND NOT ohne_zweitfreigabe AND entschieden_von IS NOT NULL AND entschieden_am IS NOT NULL)
                    OR (entscheidung = 'zurueckgezogen' AND NOT ohne_zweitfreigabe AND entschieden_von IS NULL AND entschieden_am IS NOT NULL)),
                CONSTRAINT rolle_recht_aenderung_ablehnung_begruendet CHECK (entscheidung IS DISTINCT FROM 'abgelehnt' OR nullif(btrim(ablehnungsgrund), '') IS NOT NULL)
            )
        SQL);
        DB::statement("COMMENT ON TABLE rolle_recht_aenderung IS 'Zugang: Antrag, die Rechte einer Rolle ab einem Tag zu ändern, mit Entscheidung (Fachkonzept 4.3, I63 bis I65)'");
        // Je Rolle höchstens ein offener Antrag, damit zwei Anträge sich nicht gegenseitig überholen
        DB::statement('CREATE UNIQUE INDEX rolle_recht_aenderung_ein_offener ON rolle_recht_aenderung (rolle) WHERE entschieden_am IS NULL');

        // I65 in der Datenbank: Wer eine eigene Rolle erweitert, setzt nicht selbst um (außer in der Einrichtung, E-38)
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION rolle_recht_aenderung_i65() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.ohne_zweitfreigabe AND NOT NEW.in_einrichtung AND cardinality(NEW.erteilen) > 0 AND EXISTS (
                    SELECT 1 FROM rolle_zuweisung z
                     WHERE z.user_id = NEW.beantragt_von AND z.rolle = NEW.rolle AND z.status = 'aktiv'
                       AND z.gueltig && daterange(least(current_date, NEW.ab), null)) THEN
                    RAISE EXCEPTION 'Rechte einer eigenen Rolle erweitert man nicht allein; das bestätigt eine zweite Person (I65).'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER i65 BEFORE INSERT ON rolle_recht_aenderung FOR EACH ROW EXECUTE FUNCTION rolle_recht_aenderung_i65();
        SQL);

        // Nachkontrolle (I64): Änderungen ohne Zweitfreigabe stehen in der Sicht, die übrigen Zweige bleiben, wie sie sind
        $bisher = rtrim((string) DB::scalar("select pg_get_viewdef('nachkontrolle'::regclass, true)"), "; \n");
        DB::statement("CREATE OR REPLACE VIEW nachkontrolle AS {$bisher}
            UNION ALL
            SELECT 'rechtematrix'::text, a.id, a.beantragt_von, a.beantragt_am,
                   'Rechte der Rolle „' || r.bezeichnung || '“ ab ' || to_char(a.ab, 'DD.MM.YYYY') || ': '
                   || concat_ws('; ', CASE WHEN cardinality(a.erteilen) > 0 THEN 'dazu ' || array_to_string(a.erteilen, ', ') END,
                                      CASE WHEN cardinality(a.entziehen) > 0 THEN 'weg ' || array_to_string(a.entziehen, ', ') END)
              FROM rolle_recht_aenderung a JOIN rolle r ON r.schluessel = a.rolle WHERE a.ohne_zweitfreigabe");

        Protokoll::fuehren('rolle_recht_aenderung');
        Rechte::anfuegen('rolle_recht_aenderung');
        Abschluss::spalten('rolle_recht_aenderung', ['entschieden_am', 'entscheidung', 'entschieden_von', 'ablehnungsgrund']);
    }
};

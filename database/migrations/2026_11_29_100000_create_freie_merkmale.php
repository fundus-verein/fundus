<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Freie Merkmale (Fachkonzept 5.4.1, 6.4): Zusatzangaben, die der Verein selbst definiert, z. B.
 * „Kind in Klasse“, „Helferbereitschaft“, „Branche“. Keine Zusatzspalten am Partner, sondern je
 * Definition eine eigene Zeitreihe mit Historie, Sichtbarkeit und Aufbewahrungsklasse (Abwägung 5.5).
 *
 *   merkmalsdefinition (+ _zustand)  Anker: Datentyp und „gilt für“ (ändern sich nie, sonst passten alte
 *                                    Werte nicht mehr). Zustand: Bezeichnung, Auswahlwerte, Recht zum
 *                                    Sehen, im Portal pflegbar, Aufbewahrungsklasse, Erläuterung.
 *   merkmalswert (+ _zustand)        Anker: Partner + Definition. Zustand: der Wert als Text in fester
 *                                    Schreibweise (Zahl mit Punkt, Datum JJJJ-MM-TT, „ja“/„nein“).
 *
 * I24 prüft die Datenbank: Werte nur, solange die Definition gilt, und nur beim passenden Partnertyp.
 * Merkmale an der Mitgliedschaft (statt am Partner) und „erforderliche Einwilligung“ kommen später
 * (mit Einwilligungen bzw. wenn ein Verein sie braucht).
 *
 * Rechte: Definitionen pflegt „Freie Merkmale und Gruppen definieren“, Werte „Mitglied anlegen und
 * ändern“; das Recht zum Sehen bestimmt jede Definition selbst. Darum kein neues Recht.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->definition();
        $this->wert();
    }

    private function definition(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE merkmalsdefinition (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                datentyp    text        NOT NULL CHECK (datentyp IN ('text', 'zahl', 'datum', 'janein', 'auswahl')),
                gilt_fuer   text        NOT NULL CHECK (gilt_fuer IN ('person', 'organisation', 'beide')),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE merkmalsdefinition_zustand (
                id                    bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                merkmalsdefinition_id bigint    NOT NULL REFERENCES merkmalsdefinition (id),
                gueltig               daterange NOT NULL,
                bezeichnung           text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                auswahlwerte          text[]    CHECK (cardinality(auswahlwerte) > 0 AND array_position(auswahlwerte, NULL) IS NULL),
                recht_sehen           text      NOT NULL REFERENCES recht (schluessel),
                im_portal             boolean   NOT NULL DEFAULT false,
                aufbewahrungsklasse   text      NOT NULL REFERENCES aufbewahrungsklasse (schluessel),
                erlaeuterung          text,
                CONSTRAINT merkmalsdefinition_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT merkmalsdefinition_zustand_ohne_ueberschneidung UNIQUE (merkmalsdefinition_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT merkmalsdefinition_bezeichnung_eindeutig UNIQUE (bezeichnung, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        // Auswahlwerte genau bei Datentyp „Auswahl“ (der Datentyp steht am Anker, darum Trigger statt CHECK)
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION merkmalsdefinition_auswahl() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF ((SELECT datentyp FROM merkmalsdefinition WHERE id = NEW.merkmalsdefinition_id) = 'auswahl')
                   <> (NEW.auswahlwerte IS NOT NULL) THEN
                    RAISE EXCEPTION 'Auswahlwerte gibt es genau beim Datentyp „Auswahl“.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER merkmalsdefinition_auswahl
                BEFORE INSERT OR UPDATE ON merkmalsdefinition_zustand
                FOR EACH ROW EXECUTE FUNCTION merkmalsdefinition_auswahl();
        SQL);

        Protokoll::fuehren('merkmalsdefinition');
        Protokoll::fuehren('merkmalsdefinition_zustand');
        Rechte::anfuegen('merkmalsdefinition');
        Rechte::schreiben('merkmalsdefinition_zustand');
    }

    private function wert(): void
    {
        // Der eindeutige Schlüssel beginnt mit partner_id und deckt „alle Merkmale eines Partners“ ab
        DB::statement(<<<'SQL'
            CREATE TABLE merkmalswert (
                id                    bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id            bigint      NOT NULL REFERENCES partner (id),
                merkmalsdefinition_id bigint      NOT NULL REFERENCES merkmalsdefinition (id),
                angelegt_am           timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT merkmalswert_einmal_je_partner UNIQUE (partner_id, merkmalsdefinition_id)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE merkmalswert_zustand (
                id              bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                merkmalswert_id bigint    NOT NULL REFERENCES merkmalswert (id),
                gueltig         daterange NOT NULL,
                wert            text      NOT NULL CHECK (btrim(wert) <> ''),
                CONSTRAINT merkmalswert_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT merkmalswert_zustand_ohne_ueberschneidung UNIQUE (merkmalswert_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        // I24 und Datentyp: Wert passt zur Definition, die im ganzen Zeitraum gilt, und zum Partnertyp
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION merkmalswert_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_definition bigint;
                v_datentyp   text;
                v_gilt_fuer  text;
                v_typ        text;
                v_auswahl    text[];
            BEGIN
                SELECT w.merkmalsdefinition_id, d.datentyp, d.gilt_fuer, p.typ
                  INTO v_definition, v_datentyp, v_gilt_fuer, v_typ
                  FROM merkmalswert w
                  JOIN merkmalsdefinition d ON d.id = w.merkmalsdefinition_id
                  JOIN partner p ON p.id = w.partner_id
                 WHERE w.id = NEW.merkmalswert_id;

                IF v_gilt_fuer <> 'beide' AND v_gilt_fuer <> v_typ THEN
                    RAISE EXCEPTION 'Dieses Merkmal gilt nur für %.', CASE v_gilt_fuer WHEN 'person' THEN 'Personen' ELSE 'Organisationen' END
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NOT coalesce((SELECT range_agg(gueltig) FROM merkmalsdefinition_zustand
                                  WHERE merkmalsdefinition_id = v_definition) @> NEW.gueltig, false) THEN
                    RAISE EXCEPTION 'Das Merkmal gilt nicht im ganzen Zeitraum %.', NEW.gueltig USING ERRCODE = 'check_violation';
                END IF;

                IF v_datentyp = 'zahl' AND NEW.wert !~ '^-?[0-9]+(\.[0-9]+)?$' THEN
                    RAISE EXCEPTION 'Keine Zahl: %', NEW.wert USING ERRCODE = 'check_violation';
                ELSIF v_datentyp = 'datum' AND (NEW.wert !~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' OR to_char(to_date(NEW.wert, 'YYYY-MM-DD'), 'YYYY-MM-DD') <> NEW.wert) THEN
                    RAISE EXCEPTION 'Kein Datum: %', NEW.wert USING ERRCODE = 'check_violation';
                ELSIF v_datentyp = 'janein' AND NEW.wert NOT IN ('ja', 'nein') THEN
                    RAISE EXCEPTION 'Nur „ja“ oder „nein“: %', NEW.wert USING ERRCODE = 'check_violation';
                ELSIF v_datentyp = 'auswahl' THEN
                    SELECT auswahlwerte INTO v_auswahl FROM merkmalsdefinition_zustand
                     WHERE merkmalsdefinition_id = v_definition AND gueltig @> lower(NEW.gueltig);
                    IF NOT (NEW.wert = ANY (v_auswahl)) THEN
                        RAISE EXCEPTION 'Kein Auswahlwert des Merkmals: %', NEW.wert USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER merkmalswert_pruefen
                BEFORE INSERT OR UPDATE ON merkmalswert_zustand
                FOR EACH ROW EXECUTE FUNCTION merkmalswert_pruefen();
        SQL);

        Protokoll::fuehren('merkmalswert');
        Protokoll::fuehren('merkmalswert_zustand');
        Rechte::anfuegen('merkmalswert');
        Rechte::schreiben('merkmalswert_zustand');
    }
};

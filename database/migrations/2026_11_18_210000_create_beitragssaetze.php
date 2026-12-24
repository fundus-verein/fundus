<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Beitragsarten und Beitragssätze (Fachkonzept 5.4.3, 7.1, 7.2): der erste Baustein des Moduls
 * Beiträge. Die Beitragsvereinbarung je Mitgliedschaft, Beitragslauf und Forderungen folgen.
 *
 *   beitragsart (+ _zustand)  Katalog: Mitgliedsbeitrag, Aufnahmegebühr, Umlage …; mit „gilt ab“
 *   beitragssatz              Regelliste: je Beitragsart und Mitgliedsart der Fest- bzw.
 *                             Mindestbetrag je Jahr ab einem Datum, mit Grundlage (Beitragsordnung)
 *   beitragssatz_antrag       Ein Beitragssatz ist ein finanzieller Wert (5.12 Regel 8): Er gilt erst,
 *                             wenn eine zweite Person ihn umsetzt, solange die Freigabe „finanzielle
 *                             Parameter“ eingeschaltet ist. Aufbau wie parameter_antrag.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE beitragsart (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE beitragsart_zustand (
                id                   bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                beitragsart_id       bigint    NOT NULL REFERENCES beitragsart (id),
                gueltig              daterange NOT NULL,
                bezeichnung          text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                -- regelmäßig (Mitgliedsbeitrag), einmalig (Aufnahmegebühr), Umlage (nur mit Satzungsgrundlage, I55)
                kategorie            text      NOT NULL CHECK (kategorie IN ('regelmaessig', 'einmalig', 'umlage')),
                -- wohin Beitragseingänge im Kassenbuch vorgeschlagen werden
                buchungskategorie_id bigint    REFERENCES buchungskategorie (id),
                CONSTRAINT beitragsart_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT beitragsart_zustand_ohne_ueberschneidung UNIQUE (beitragsart_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT beitragsart_bezeichnung_eindeutig UNIQUE (bezeichnung, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        // Betrag je Jahr (Bezugszeitraum Jahr, 5.4.3); Rhythmen rechnen davon anteilig
        DB::statement(<<<'SQL'
            CREATE TABLE beitragssatz (
                id               bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                beitragsart_id   bigint        NOT NULL REFERENCES beitragsart (id),
                mitgliedsart_id  bigint        NOT NULL REFERENCES mitgliedsart (id),
                gueltig          daterange     NOT NULL,
                mindestbetrag    numeric(10,2) NOT NULL CHECK (mindestbetrag >= 0),
                vorschlagsbetrag numeric(10,2) CHECK (vorschlagsbetrag >= mindestbetrag),
                grundlage        text          NOT NULL CHECK (btrim(grundlage) <> ''),
                kommentar        text,
                CONSTRAINT beitragssatz_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT beitragssatz_ohne_ueberschneidung UNIQUE (beitragsart_id, mitgliedsart_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE beitragssatz_antrag (
                id                 bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                beitragsart_id     bigint        NOT NULL REFERENCES beitragsart (id),
                mitgliedsart_id    bigint        NOT NULL REFERENCES mitgliedsart (id),
                ab                 date          NOT NULL,
                mindestbetrag      numeric(10,2) NOT NULL CHECK (mindestbetrag >= 0),
                vorschlagsbetrag   numeric(10,2) CHECK (vorschlagsbetrag >= mindestbetrag),
                grundlage          text          NOT NULL CHECK (btrim(grundlage) <> ''),
                kommentar          text,
                status             text          NOT NULL CHECK (status IN ('beantragt', 'umgesetzt', 'abgelehnt', 'zurueckgezogen')),
                beantragt_von      bigint        NOT NULL REFERENCES users (id),
                beantragt_am       timestamptz   NOT NULL DEFAULT now(),
                entschieden_von    bigint        REFERENCES users (id),
                entschieden_am     timestamptz,
                ablehnungsgrund    text,
                ohne_zweitfreigabe boolean       NOT NULL DEFAULT false,
                CONSTRAINT beitragssatz_antrag_vier_augen CHECK (entschieden_von IS DISTINCT FROM beantragt_von),
                CONSTRAINT beitragssatz_antrag_entscheidung CHECK (
                    (status IN ('beantragt', 'zurueckgezogen') AND entschieden_von IS NULL AND NOT ohne_zweitfreigabe)
                    OR (status = 'umgesetzt' AND ohne_zweitfreigabe AND entschieden_von IS NULL)
                    OR (status IN ('umgesetzt', 'abgelehnt') AND NOT ohne_zweitfreigabe AND entschieden_von IS NOT NULL AND entschieden_am IS NOT NULL)),
                CONSTRAINT beitragssatz_antrag_ablehnung_begruendet CHECK (status <> 'abgelehnt' OR nullif(trim(ablehnungsgrund), '') IS NOT NULL)
            )
        SQL);
        DB::statement("CREATE UNIQUE INDEX beitragssatz_antrag_ein_offener ON beitragssatz_antrag (beitragsart_id, mitgliedsart_id) WHERE status = 'beantragt'");

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION beitragssatz_antrag_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Ein Antrag zum Beitragssatz wird nicht gelöscht, sondern zurückgezogen oder abgelehnt.'
                        USING ERRCODE = 'check_violation';
                END IF;
                IF (to_jsonb(NEW) - 'status' - 'entschieden_von' - 'entschieden_am' - 'ablehnungsgrund')
                   IS DISTINCT FROM (to_jsonb(OLD) - 'status' - 'entschieden_von' - 'entschieden_am' - 'ablehnungsgrund') THEN
                    RAISE EXCEPTION 'Ein Antrag zum Beitragssatz lässt sich nicht umschreiben; bitte zurückziehen und neu beantragen.'
                        USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.status <> 'beantragt' THEN
                    RAISE EXCEPTION 'Der Antrag ist abgeschlossen (%).', OLD.status USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER beitragssatz_antrag_schuetzen
                BEFORE UPDATE OR DELETE ON beitragssatz_antrag
                FOR EACH ROW EXECUTE FUNCTION beitragssatz_antrag_schuetzen();
        SQL);

        foreach (['beitragsart', 'beitragsart_zustand', 'beitragssatz', 'beitragssatz_antrag'] as $tabelle) {
            Protokoll::fuehren($tabelle);
        }
        Rechte::schreiben('beitragsart', 'beitragsart_zustand', 'beitragssatz', 'beitragssatz_antrag');
    }
};

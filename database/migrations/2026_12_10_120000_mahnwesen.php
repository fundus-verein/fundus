<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mahnwesen (Fachkonzept 7.7, Ereignis „Mahnung“ 5.4.3, Regelliste „Mahnstufen“ 5.12).
 *
 *   mahnstufe (+ _zustand)   Regelliste des Vereins mit „gilt ab“: Bezeichnung, Reihenfolge und
 *                            Abstand in Tagen (Stufe 1 ab Fälligkeit, jede weitere ab der vorigen
 *                            Mahnung). Plattform-Vorgabe: Zahlungserinnerung nach 14 Tagen, Mahnung
 *                            nach weiteren 14 Tagen, keine Gebühr. Mahngebühren folgen mit den
 *                            sonstigen Forderungen (Leistungsart, 7.9).
 *   mahnung                  Ereignis je Schuldner und Stufe: Tag, Summe der gemahnten offenen Beträge,
 *                            Momentaufnahme der Stufe (Reihenfolge, Bezeichnung) und die Nachricht
 *                            im Kommunikationsmodul (leer, wenn ohne Vorlage vermerkt).
 *   mahnung_forderung        die gemahnten Forderungen mit ihrem offenen Betrag am Mahntag.
 *   mahnsperre               je Person ein Zeitraum ohne Mahnungen (z. B. während einer Klärung), mit
 *                            Grund. Endet eine Sperre, wird nur ihr Ende gesetzt.
 *
 * Hart in der Datenbank: Eine Mahnung mahnt nur Forderungen ihres Schuldners; je Forderung höchstens
 * eine Mahnung je Stufe; Mahnungen sind unveränderlich. Sperren derselben Person überschneiden sich nie.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE mahnstufe (
                id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                schluessel text   NOT NULL UNIQUE CHECK (schluessel ~ '^[a-z0-9_]+$')
            )
        SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE mahnstufe_zustand (
                id           bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mahnstufe_id bigint    NOT NULL REFERENCES mahnstufe (id),
                gueltig      daterange NOT NULL,
                bezeichnung  text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                reihenfolge  smallint  NOT NULL CHECK (reihenfolge BETWEEN 1 AND 9),
                abstand_tage smallint  NOT NULL CHECK (abstand_tage BETWEEN 1 AND 365),
                CONSTRAINT mahnstufe_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT mahnstufe_zustand_ohne_ueberschneidung UNIQUE (mahnstufe_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT mahnstufe_reihenfolge_eindeutig UNIQUE (reihenfolge, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        // Vorgabe 5.12: Erinnerung nach 14 Tagen, Mahnung nach weiteren 14 Tagen, keine Gebühr
        foreach ([['erinnerung', 'Zahlungserinnerung', 1], ['mahnung_1', '1. Mahnung', 2]] as [$schluessel, $bezeichnung, $reihenfolge]) {
            $id = DB::selectOne('insert into mahnstufe (schluessel) values (?) returning id', [$schluessel])->id;
            DB::insert("insert into mahnstufe_zustand (mahnstufe_id, gueltig, bezeichnung, reihenfolge, abstand_tage)
                        values (?, daterange('2000-01-01', null), ?, ?, 14)", [$id, $bezeichnung, $reihenfolge]);
        }

        DB::statement(<<<'SQL'
            CREATE TABLE mahnung (
                id                   bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                schuldner_partner_id bigint        NOT NULL REFERENCES partner (id),
                mahnstufe_id         bigint        NOT NULL REFERENCES mahnstufe (id),
                reihenfolge          smallint      NOT NULL CHECK (reihenfolge BETWEEN 1 AND 9),
                bezeichnung          text          NOT NULL CHECK (btrim(bezeichnung) <> ''),
                tag                  date          NOT NULL,
                betrag               numeric(10,2) NOT NULL CHECK (betrag > 0),
                nachricht_id         bigint        UNIQUE REFERENCES nachricht (id),
                erstellt_von         bigint        NOT NULL REFERENCES users (id),
                erstellt_am          timestamptz   NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE INDEX mahnung_schuldner_index ON mahnung (schuldner_partner_id)');

        // Die Reihenfolge steht zusätzlich hier, damit „je Forderung eine Mahnung je Stufe“ eindeutig ist
        DB::statement(<<<'SQL'
            CREATE TABLE mahnung_forderung (
                mahnung_id   bigint        NOT NULL REFERENCES mahnung (id),
                forderung_id bigint        NOT NULL REFERENCES forderung (id),
                reihenfolge  smallint      NOT NULL,
                offen        numeric(10,2) NOT NULL CHECK (offen > 0),
                PRIMARY KEY (mahnung_id, forderung_id),
                CONSTRAINT mahnung_forderung_einmal_je_stufe UNIQUE (forderung_id, reihenfolge)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE mahnsperre (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id  bigint      NOT NULL REFERENCES partner (id),
                gueltig     daterange   NOT NULL,
                grund       text        NOT NULL CHECK (btrim(grund) <> ''),
                CONSTRAINT mahnsperre_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT mahnsperre_ohne_ueberschneidung UNIQUE (partner_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION mahnung_forderung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_mahnung mahnung%ROWTYPE;
            BEGIN
                SELECT * INTO v_mahnung FROM mahnung WHERE id = NEW.mahnung_id;
                IF NEW.reihenfolge <> v_mahnung.reihenfolge THEN
                    RAISE EXCEPTION 'Die Stufe der Forderung passt nicht zur Mahnung %.', NEW.mahnung_id USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT FROM forderung f WHERE f.id = NEW.forderung_id AND f.schuldner_partner_id = v_mahnung.schuldner_partner_id) THEN
                    RAISE EXCEPTION 'Eine Mahnung mahnt nur Forderungen ihres Schuldners (Forderung %).', NEW.forderung_id USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER mahnung_forderung_pruefen
                BEFORE INSERT ON mahnung_forderung
                FOR EACH ROW EXECUTE FUNCTION mahnung_forderung_pruefen();
        SQL);

        foreach (['mahnung', 'mahnung_forderung'] as $tabelle) {
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
            Rechte::anfuegen($tabelle);
        }
        Protokoll::fuehren('mahnstufe');
        Protokoll::fuehren('mahnstufe_zustand');
        Protokoll::fuehren('mahnung');
        Protokoll::fuehren('mahnung_forderung', 'mahnung_id');
        Protokoll::fuehren('mahnsperre');
        Rechte::anfuegen('mahnstufe');
        Rechte::schreiben('mahnstufe_zustand');
        Rechte::schreiben('mahnsperre');
    }
};

<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Sammelüberweisung (Fachkonzept 10.13, 7.10) und Zweck „Rechnung“ (7.9). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE ueberweisungsdatei (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nachricht_id  text        NOT NULL UNIQUE,
                geldkonto_id  bigint      NOT NULL REFERENCES geldkonto (id),
                summe         betrag      NOT NULL CHECK (summe > 0),
                anzahl        int         NOT NULL CHECK (anzahl > 0),
                sha256        text        NOT NULL CHECK (sha256 ~ '^[0-9a-f]{64}$'),
                erzeugt_am    timestamptz NOT NULL DEFAULT now(),
                erzeugt_von   bigint      NOT NULL REFERENCES users (id),
                verworfen_am  timestamptz,
                verworfen_von bigint      REFERENCES users (id),
                verwerfungsgrund text     CHECK (btrim(verwerfungsgrund) <> ''),
                CONSTRAINT ueberweisungsdatei_verworfen CHECK ((verworfen_am IS NULL) = (verworfen_von IS NULL) AND (verworfen_am IS NULL) = (verwerfungsgrund IS NULL))
            );
            COMMENT ON TABLE ueberweisungsdatei IS 'Kassenbuch: erzeugte Datei mit Sammelüberweisungen';
            CREATE TABLE ueberweisungsdatei_position (
                id                       bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                ueberweisungsdatei_id    bigint NOT NULL REFERENCES ueberweisungsdatei (id),
                auslagenantrag_id        bigint REFERENCES auslagenantrag (id),
                guthaben_rueckzahlung_id bigint REFERENCES guthaben_rueckzahlung (id),
                betrag                   betrag NOT NULL CHECK (betrag > 0),
                CONSTRAINT ueberweisungsdatei_position_wofuer CHECK (num_nonnulls(auslagenantrag_id, guthaben_rueckzahlung_id) = 1)
            );
            COMMENT ON TABLE ueberweisungsdatei_position IS 'Kassenbuch: Auszahlung in einer Überweisungsdatei';

            -- Keine Auszahlung in zwei geltenden Dateien: sonst überweist die Bank doppelt
            CREATE FUNCTION ueberweisungsdatei_position_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('ueberweisungsdatei'));
                IF EXISTS (SELECT 1 FROM ueberweisungsdatei_position p JOIN ueberweisungsdatei d ON d.id = p.ueberweisungsdatei_id AND d.verworfen_am IS NULL
                            WHERE (p.auslagenantrag_id = NEW.auslagenantrag_id OR p.guthaben_rueckzahlung_id = NEW.guthaben_rueckzahlung_id)) THEN
                    RAISE EXCEPTION 'Diese Auszahlung steht schon in einer Überweisungsdatei.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER ueberweisungsdatei_position_pruefen BEFORE INSERT ON ueberweisungsdatei_position FOR EACH ROW EXECUTE FUNCTION ueberweisungsdatei_position_pruefen();
        SQL);
        Abschluss::spalten('ueberweisungsdatei', ['verworfen_am', 'verworfen_von', 'verwerfungsgrund']);
        Protokoll::fuehren('ueberweisungsdatei');
        Protokoll::fuehren('ueberweisungsdatei_position');
        Rechte::anfuegen('ueberweisungsdatei', 'ueberweisungsdatei_position');
        DB::insert("insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal) values ('rechnung', 'Rechnung', true, 'nie', null, '{email,brief}'::text[], 'email')");
    }
};

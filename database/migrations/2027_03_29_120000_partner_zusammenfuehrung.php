<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Partner zusammenführen (Fachkonzept 5.4.1, 6.4) und Massenänderungen mit Vorschau (6.4, I69). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE partner_zusammenfuehrung (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                uebernommen_id  bigint      NOT NULL REFERENCES partner (id),
                ziel_id         bigint      NOT NULL REFERENCES partner (id),
                grund           text        NOT NULL CHECK (btrim(grund) <> ''),
                am              timestamptz NOT NULL DEFAULT now(),
                durch           bigint      NOT NULL REFERENCES users (id),
                aufgehoben_am   timestamptz,
                aufgehoben_von  bigint      REFERENCES users (id),
                aufhebungsgrund text        CHECK (btrim(aufhebungsgrund) <> ''),
                CONSTRAINT partner_zusammenfuehrung_verschieden CHECK (uebernommen_id <> ziel_id),
                CONSTRAINT partner_zusammenfuehrung_aufhebung CHECK ((aufgehoben_am IS NULL) = (aufgehoben_von IS NULL) AND (aufgehoben_am IS NULL) = (aufhebungsgrund IS NULL))
            );
            COMMENT ON TABLE partner_zusammenfuehrung IS 'Partner: doppelt angelegte Partner, die zusammengehören';
            CREATE UNIQUE INDEX partner_zusammenfuehrung_einmal ON partner_zusammenfuehrung (uebernommen_id) WHERE aufgehoben_am IS NULL;

            CREATE FUNCTION partner_zusammenfuehrung_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('partner_zusammenfuehrung'));
                IF (SELECT typ FROM partner WHERE id = NEW.uebernommen_id) <> (SELECT typ FROM partner WHERE id = NEW.ziel_id) THEN
                    RAISE EXCEPTION 'Nur Partner desselben Typs lassen sich zusammenführen.';
                END IF;
                -- Keine Ketten: Sonst hinge das Rückgängigmachen von der Reihenfolge ab
                IF EXISTS (SELECT 1 FROM partner_zusammenfuehrung z WHERE z.aufgehoben_am IS NULL AND (z.uebernommen_id = NEW.ziel_id OR z.ziel_id = NEW.uebernommen_id)) THEN
                    RAISE EXCEPTION 'Einer der Partner ist schon Teil einer Zusammenführung. Bitte zuerst diese aufheben oder mit dem führenden Partner zusammenführen.';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER partner_zusammenfuehrung_pruefen BEFORE INSERT ON partner_zusammenfuehrung FOR EACH ROW EXECUTE FUNCTION partner_zusammenfuehrung_pruefen();

            CREATE TABLE massenaenderung (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art             text        NOT NULL CHECK (art IN ('mitgliedsart', 'jahresbetrag', 'gruppe', 'gruppe_austragen', 'merkmal')),
                werte           jsonb       NOT NULL,
                beschreibung    text        NOT NULL CHECK (btrim(beschreibung) <> ''),
                gilt_ab         date        NOT NULL,
                auswahl         text        NOT NULL CHECK (btrim(auswahl) <> ''),
                stichtag        date        NOT NULL,
                trefferzahl     int         NOT NULL CHECK (trefferzahl > 0),
                angelegt_am     timestamptz NOT NULL DEFAULT now(),
                angelegt_von    bigint      NOT NULL REFERENCES users (id),
                ausgefuehrt_am  timestamptz,
                ausgefuehrt_von bigint      REFERENCES users (id),
                CONSTRAINT massenaenderung_ausgefuehrt CHECK ((ausgefuehrt_am IS NULL) = (ausgefuehrt_von IS NULL))
            );
            COMMENT ON TABLE massenaenderung IS 'Mitglieder: Änderung an einer festgehaltenen Auswahl mit Vorschau';
            CREATE TABLE massenaenderung_position (
                id                 bigint NOT NULL GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                massenaenderung_id bigint NOT NULL REFERENCES massenaenderung (id),
                partner_id         bigint NOT NULL REFERENCES partner (id),
                mitgliedschaft_id  bigint NOT NULL REFERENCES mitgliedschaft (id),
                alt                text,
                neu                text,
                hindernis          text CHECK (btrim(hindernis) <> ''),
                ergebnis           text CHECK (ergebnis IN ('geaendert', 'uebersprungen', 'fehler')),
                fehler             text,
                CONSTRAINT massenaenderung_position_einmal UNIQUE (massenaenderung_id, mitgliedschaft_id),
                CONSTRAINT massenaenderung_position_fehler CHECK ((ergebnis = 'fehler') IS NOT DISTINCT FROM (fehler IS NOT NULL) OR ergebnis IS NULL)
            );
            COMMENT ON TABLE massenaenderung_position IS 'Mitglieder: je Mitglied alter und neuer Wert einer Massenänderung';
        SQL);
        Abschluss::spalten('partner_zusammenfuehrung', ['aufgehoben_am', 'aufgehoben_von', 'aufhebungsgrund']);
        Abschluss::spalten('massenaenderung', ['ausgefuehrt_am', 'ausgefuehrt_von']);
        Protokoll::fuehren('partner_zusammenfuehrung');
        Protokoll::fuehren('massenaenderung');
        Protokoll::fuehren('massenaenderung_position', 'id', ['alt', 'neu', 'fehler']);
        Rechte::anfuegen('partner_zusammenfuehrung', 'massenaenderung');
        Rechte::fortfuehren('massenaenderung_position');
    }
};

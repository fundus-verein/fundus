<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Wiederherstellungstests (18.2, 18.6), Wiedervorlagen (6.4), Guthaben zurückzahlen (7.10, 6.2), Antragstellerzugang (13.3, 15.3). */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE sicherung_test (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art           text        NOT NULL CHECK (art IN ('wiederherstellung', 'ausfall')),
                am            date        NOT NULL,
                ergebnis      text        NOT NULL CHECK (ergebnis IN ('bestanden', 'mit Mängeln', 'gescheitert')),
                beteiligt     text        NOT NULL CHECK (btrim(beteiligt) <> ''),
                bemerkung     text        CHECK (btrim(bemerkung) <> ''),
                erfasst_am    timestamptz NOT NULL DEFAULT now(),
                erfasst_von   bigint      NOT NULL REFERENCES users (id),
                CONSTRAINT sicherung_test_mangel CHECK (ergebnis = 'bestanden' OR bemerkung IS NOT NULL)
            );
            COMMENT ON TABLE sicherung_test IS 'Betrieb: Wiederherstellungs- und Ausfalltests';

            CREATE TABLE wiedervorlage (
                id             bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id     bigint      REFERENCES partner (id),
                titel          text        NOT NULL CHECK (btrim(titel) <> ''),
                datum          date        NOT NULL,
                verantwortlich bigint      NOT NULL REFERENCES users (id),
                bemerkung      text        CHECK (btrim(bemerkung) <> ''),
                angelegt_am    timestamptz NOT NULL DEFAULT now(),
                angelegt_von   bigint      NOT NULL REFERENCES users (id),
                erledigt_am    timestamptz,
                erledigt_von   bigint      REFERENCES users (id),
                CONSTRAINT wiedervorlage_erledigt CHECK ((erledigt_am IS NULL) = (erledigt_von IS NULL))
            );
            COMMENT ON TABLE wiedervorlage IS 'Mitglieder: Wiedervorlage mit Datum und Verantwortlichem';

            CREATE TABLE guthaben_rueckzahlung (
                id                  bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                guthaben_id         bigint      NOT NULL REFERENCES guthaben (id),
                betrag              betrag      NOT NULL CHECK (betrag > 0),
                kontoinhaber        text        NOT NULL CHECK (btrim(kontoinhaber) <> ''),
                iban_verschluesselt text        NOT NULL,
                an_erben            boolean     NOT NULL DEFAULT false,
                nachweis_dokument_id bigint     REFERENCES dokument (id),
                beantragt_am        timestamptz NOT NULL DEFAULT now(),
                beantragt_von       bigint      NOT NULL REFERENCES users (id),
                entschieden_am      timestamptz,
                entschieden_von     bigint      REFERENCES users (id),
                ergebnis            text        CHECK (ergebnis IN ('freigegeben', 'abgelehnt')),
                grund               text        CHECK (btrim(grund) <> ''),
                ausgezahlt_am       date,
                kontoumsatz_id      bigint      UNIQUE REFERENCES kontoumsatz (id),
                abweichung          text        CHECK (btrim(abweichung) <> ''),
                CONSTRAINT guthaben_rueckzahlung_erben CHECK (NOT an_erben OR nachweis_dokument_id IS NOT NULL),
                CONSTRAINT guthaben_rueckzahlung_entscheidung CHECK ((entschieden_am IS NULL) = (entschieden_von IS NULL) AND (entschieden_am IS NULL) = (ergebnis IS NULL) AND (ergebnis IS DISTINCT FROM 'abgelehnt' OR grund IS NOT NULL)),
                -- Immer zwei Personen (7.10, 6.2)
                CONSTRAINT guthaben_rueckzahlung_zwei_personen CHECK (entschieden_von IS DISTINCT FROM beantragt_von),
                CONSTRAINT guthaben_rueckzahlung_auszahlung CHECK ((ausgezahlt_am IS NULL) = (kontoumsatz_id IS NULL) AND (ausgezahlt_am IS NULL OR ergebnis = 'freigegeben') AND (abweichung IS NULL OR ausgezahlt_am IS NOT NULL))
            );
            COMMENT ON TABLE guthaben_rueckzahlung IS 'Beiträge: Rückzahlung eines Guthabens, auch an Erben';

            CREATE OR REPLACE FUNCTION guthaben_rest(p_guthaben bigint) RETURNS numeric LANGUAGE sql STABLE SET search_path TO fundus, public AS $$
                SELECT CASE WHEN g.aufgehoben_am IS NOT NULL THEN 0
                            ELSE g.betrag - coalesce((SELECT sum(z.betrag) FROM zahlung z WHERE z.guthaben_id = g.id AND z.aufgehoben_am IS NULL), 0)
                                          - coalesce((SELECT sum(r.betrag) FROM guthaben_rueckzahlung r WHERE r.guthaben_id = g.id AND r.ergebnis IS DISTINCT FROM 'abgelehnt'), 0) END
                  FROM guthaben g WHERE g.id = p_guthaben
            $$;
            CREATE FUNCTION guthaben_rueckzahlung_pruefen() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('guthaben'), (NEW.guthaben_id % 2147483647)::integer);
                IF NEW.betrag > guthaben_rest(NEW.guthaben_id) THEN
                    RAISE EXCEPTION 'Vom Guthaben % sind nur noch % € übrig.', NEW.guthaben_id, guthaben_rest(NEW.guthaben_id) USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER guthaben_rueckzahlung_pruefen BEFORE INSERT ON guthaben_rueckzahlung FOR EACH ROW EXECUTE FUNCTION guthaben_rueckzahlung_pruefen();
            CREATE FUNCTION guthaben_rueckzahlung_umsatz() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.kontoumsatz_id IS NOT NULL AND (SELECT k.betrag::numeric FROM kontoumsatz k WHERE k.id = NEW.kontoumsatz_id) <> -NEW.betrag::numeric THEN
                    RAISE EXCEPTION 'Der Kontoumsatz passt nicht zum Betrag der Rückzahlung.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER guthaben_rueckzahlung_umsatz BEFORE UPDATE ON guthaben_rueckzahlung FOR EACH ROW EXECUTE FUNCTION guthaben_rueckzahlung_umsatz();

            CREATE TABLE antrag_zugang (
                id           bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                antrag_id    bigint      NOT NULL REFERENCES antrag (id),
                email        text        NOT NULL CHECK (email = lower(email)),
                hash         text        NOT NULL UNIQUE CHECK (hash ~ '^[0-9a-f]{64}$'),
                gueltig_bis  timestamptz NOT NULL,
                versendet_am timestamptz NOT NULL DEFAULT now(),
                versendet_von bigint     REFERENCES users (id)
            );
            COMMENT ON TABLE antrag_zugang IS 'Anträge: Zugang des Antragstellers zu seinem Antrag';
        SQL);
        Abschluss::gruppen('guthaben_rueckzahlung', [['entschieden_am', 'entschieden_von', 'ergebnis', 'grund'], ['ausgezahlt_am', 'kontoumsatz_id', 'abweichung']]);
        Protokoll::fuehren('sicherung_test');
        Protokoll::fuehren('wiedervorlage');
        Protokoll::fuehren('guthaben_rueckzahlung', 'id', ['iban_verschluesselt']);
        Protokoll::fuehren('antrag_zugang', 'id', ['hash', 'email']);
        Rechte::fortfuehren('wiedervorlage');
        Rechte::anfuegen('sicherung_test', 'guthaben_rueckzahlung', 'antrag_zugang');
    }
};

<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Spenden und Zuwendungsbestätigungen (Fachkonzept Kapitel 9, 5.4.5).
 *
 *   freistellungsbescheid           Finanzamt, Bescheidart und -datum, Zwecke, Anzeige des maschinellen Verfahrens
 *   spendenvereinbarung(_zustand)   Dauerspende ohne Mitgliedschaft (Dauerauftrag), Zeitreihe
 *   spende                          ein Ereignis: Geld, Sache oder Aufwand; Korrektur nur als Storno mit Grund
 *   zuwendungsbestaetigung          unveränderlich, fortlaufende Nummer je Jahr; nur Storno
 *   zuwendungsbestaetigung_position je Position genau eine Spende oder eine Beitragszahlung
 *
 * Regeln der Datenbank: I10 (höchstens eine nicht stornierte Bestätigung), I29 (nur Zugeflossenes), I39 (nur mit
 * gültigem Bescheid, elektronisch nur mit Anzeige), I49 (Sachspenden nur einzeln).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE freistellungsbescheid (
                id           bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art          text        NOT NULL CHECK (art IN ('freistellung', 'feststellung_60a')),
                finanzamt    text        NOT NULL CHECK (btrim(finanzamt) <> ''),
                steuernummer text        NOT NULL CHECK (btrim(steuernummer) <> ''),
                bescheid_vom date        NOT NULL,
                veranlagung  text,
                zwecke       text        NOT NULL CHECK (btrim(zwecke) <> ''),
                anzeige_am   date,
                angelegt_am  timestamptz NOT NULL DEFAULT now(),
                angelegt_von bigint      REFERENCES users (id),
                CONSTRAINT freistellungsbescheid_veranlagung CHECK (art <> 'freistellung' OR btrim(coalesce(veranlagung, '')) <> '')
            );
            COMMENT ON TABLE freistellungsbescheid IS 'Spenden: Bescheide des Finanzamts für Zuwendungsbestätigungen (I39)';

            -- § 63 Abs. 5 AO: Freistellungsbescheid höchstens fünf, Feststellung nach § 60a AO höchstens drei Jahre alt
            CREATE FUNCTION bescheid_gueltig_bis(art text, vom date) RETURNS date
            LANGUAGE sql IMMUTABLE AS $$ SELECT (vom + CASE art WHEN 'freistellung' THEN interval '5 years' ELSE interval '3 years' END)::date $$;
            GRANT EXECUTE ON FUNCTION bescheid_gueltig_bis(text, date) TO fundus_app;

            CREATE TABLE spendenvereinbarung (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id  bigint      NOT NULL REFERENCES partner (id),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            );
            COMMENT ON TABLE spendenvereinbarung IS 'Spenden: Dauerspende einer Person (Anker)';
            CREATE TABLE spendenvereinbarung_zustand (
                id                     bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                spendenvereinbarung_id bigint    NOT NULL REFERENCES spendenvereinbarung (id),
                gueltig                daterange NOT NULL,
                betrag                 betrag    NOT NULL CHECK (betrag > 0),
                rhythmus               text      NOT NULL CHECK (rhythmus IN ('monatlich', 'vierteljaehrlich', 'halbjaehrlich', 'jaehrlich')),
                status                 text      NOT NULL CHECK (status IN ('aktiv', 'pausiert')),
                projekt_id             bigint    REFERENCES projekt (id),
                CONSTRAINT spendenvereinbarung_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT spendenvereinbarung_zustand_ohne_ueberschneidung UNIQUE (spendenvereinbarung_id, gueltig WITHOUT OVERLAPS)
            );
            COMMENT ON TABLE spendenvereinbarung_zustand IS 'Spenden: Betrag, Rhythmus und Zweckbindung einer Dauerspende im Zeitverlauf';

            CREATE TABLE spende (
                id                     bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id             bigint      REFERENCES partner (id),
                art                    text        NOT NULL CHECK (art IN ('geld', 'sach', 'aufwand')),
                betrag                 betrag      NOT NULL CHECK (betrag > 0),
                datum                  date        NOT NULL,
                projekt_id             bigint      REFERENCES projekt (id),
                spendenvereinbarung_id bigint      REFERENCES spendenvereinbarung (id),
                buchung_zeile_id       bigint      REFERENCES buchung_zeile (id),
                guthaben_id            bigint      REFERENCES guthaben (id),
                auslagenantrag_id      bigint      REFERENCES auslagenantrag (id),
                sache                  text        CHECK (btrim(sache) <> ''),
                wertnachweis           text        CHECK (btrim(wertnachweis) <> ''),
                vermoegen              text        CHECK (vermoegen IN ('privat', 'betrieb', 'keine_angabe')),
                bemerkung              text,
                erfasst_am             timestamptz NOT NULL DEFAULT now(),
                erfasst_von            bigint      REFERENCES users (id),
                storniert_am           timestamptz,
                storniert_von          bigint      REFERENCES users (id),
                storno_grund           text        CHECK (btrim(storno_grund) <> ''),
                CONSTRAINT spende_sache CHECK ((art = 'sach') = (sache IS NOT NULL) AND (art = 'sach') = (wertnachweis IS NOT NULL) AND (art = 'sach') = (vermoegen IS NOT NULL)),
                CONSTRAINT spende_aufwand CHECK ((art = 'aufwand') = (auslagenantrag_id IS NOT NULL)),
                -- Geld muss nachweislich zugeflossen sein (I29): aus einer Buchung oder einem Guthaben
                CONSTRAINT spende_geld CHECK (art <> 'geld' OR num_nonnulls(buchung_zeile_id, guthaben_id) = 1),
                CONSTRAINT spende_storno CHECK ((storniert_am IS NULL) = (storno_grund IS NULL))
            );
            COMMENT ON TABLE spende IS 'Spenden: Geld-, Sach- und Aufwandsspenden (9.1)';
            CREATE UNIQUE INDEX spende_buchung_einmal ON spende (buchung_zeile_id) WHERE storniert_am IS NULL;
            CREATE UNIQUE INDEX spende_guthaben_einmal ON spende (guthaben_id) WHERE storniert_am IS NULL;
            CREATE UNIQUE INDEX spende_auslagen_einmal ON spende (auslagenantrag_id) WHERE storniert_am IS NULL;

            CREATE TABLE zuwendungsbestaetigung (
                id                       bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                jahr                     integer     NOT NULL,
                lfd                      integer     NOT NULL CHECK (lfd > 0),
                nummer                   text        NOT NULL UNIQUE,
                partner_id               bigint      NOT NULL REFERENCES partner (id),
                art                      text        NOT NULL CHECK (art IN ('geld', 'sach', 'sammel')),
                zeitraum                 daterange   NOT NULL,
                freistellungsbescheid_id bigint      NOT NULL REFERENCES freistellungsbescheid (id),
                form                     text        NOT NULL CHECK (form IN ('papier', 'elektronisch')),
                betrag                   betrag      NOT NULL CHECK (betrag > 0),
                ausgestellt_am           date        NOT NULL,
                ausgestellt_von          bigint      NOT NULL REFERENCES users (id),
                dokument_id              bigint      NOT NULL UNIQUE REFERENCES dokument (id),
                entscheidung             text,
                storniert_am             timestamptz,
                storniert_von            bigint      REFERENCES users (id),
                storno_grund             text        CHECK (btrim(storno_grund) <> ''),
                CONSTRAINT zuwendungsbestaetigung_lfd_eindeutig UNIQUE (jahr, lfd),
                CONSTRAINT zuwendungsbestaetigung_storno CHECK ((storniert_am IS NULL) = (storno_grund IS NULL) AND (storniert_am IS NULL) = (storniert_von IS NULL))
            );
            COMMENT ON TABLE zuwendungsbestaetigung IS 'Spenden: ausgestellte Zuwendungsbestätigungen, unveränderlich, nur Storno (I10, I29, I39)';
            CREATE TABLE zuwendungsbestaetigung_position (
                id                        bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                zuwendungsbestaetigung_id bigint NOT NULL REFERENCES zuwendungsbestaetigung (id),
                spende_id                 bigint REFERENCES spende (id),
                zahlung_id                bigint REFERENCES zahlung (id),
                datum                     date   NOT NULL,
                betrag                    betrag NOT NULL CHECK (betrag > 0),
                CONSTRAINT zuwendungsbestaetigung_position_eines CHECK (num_nonnulls(spende_id, zahlung_id) = 1)
            );
            COMMENT ON TABLE zuwendungsbestaetigung_position IS 'Spenden: Spende oder Beitragszahlung in einer Bestätigung';
            CREATE INDEX zuwendungsbestaetigung_position_index ON zuwendungsbestaetigung_position (zuwendungsbestaetigung_id);

            CREATE FUNCTION pruefe_zuwendungsbestaetigung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                b freistellungsbescheid;
            BEGIN
                SELECT * INTO b FROM freistellungsbescheid WHERE id = NEW.freistellungsbescheid_id;
                IF NEW.ausgestellt_am < b.bescheid_vom OR NEW.ausgestellt_am > bescheid_gueltig_bis(b.art, b.bescheid_vom) THEN
                    RAISE EXCEPTION 'Ohne gültigen Bescheid keine Zuwendungsbestätigung (I39).' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.form = 'elektronisch' AND (b.anzeige_am IS NULL OR b.anzeige_am > NEW.ausgestellt_am) THEN
                    RAISE EXCEPTION 'Elektronisch nur, wenn das Verfahren dem Finanzamt angezeigt ist (I39).' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER zuwendungsbestaetigung_pruefen BEFORE INSERT ON zuwendungsbestaetigung FOR EACH ROW EXECUTE FUNCTION pruefe_zuwendungsbestaetigung();

            CREATE FUNCTION pruefe_zuwendungsposition() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                z zuwendungsbestaetigung;
                s spende;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('zuwendung'));
                SELECT * INTO z FROM zuwendungsbestaetigung WHERE id = NEW.zuwendungsbestaetigung_id;
                IF EXISTS (SELECT FROM zuwendungsbestaetigung_position p JOIN zuwendungsbestaetigung a ON a.id = p.zuwendungsbestaetigung_id
                            WHERE a.storniert_am IS NULL AND (p.spende_id = NEW.spende_id OR p.zahlung_id = NEW.zahlung_id)) THEN
                    RAISE EXCEPTION 'Diese Zuwendung ist schon bestätigt (I10).' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.spende_id IS NOT NULL THEN
                    SELECT * INTO s FROM spende WHERE id = NEW.spende_id;
                    IF s.partner_id IS DISTINCT FROM z.partner_id OR s.betrag::numeric <> NEW.betrag::numeric OR s.datum <> NEW.datum THEN
                        RAISE EXCEPTION 'Position und Spende passen nicht zusammen.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF s.storniert_am IS NOT NULL OR EXISTS (SELECT FROM buchung_zeile bz JOIN buchung g ON g.storno_von = bz.buchung_id WHERE bz.id = s.buchung_zeile_id) THEN
                        RAISE EXCEPTION 'Bestätigt wird nur, was zugeflossen und nicht zurückgebucht ist (I29).' USING ERRCODE = 'check_violation';
                    END IF;
                    IF (s.art = 'sach') <> (z.art = 'sach') THEN
                        RAISE EXCEPTION 'Sachspenden werden nur einzeln nach eigenem Muster bestätigt (I49).' USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF z.art = 'sach' OR NOT EXISTS (
                    SELECT FROM zahlung p JOIN forderung f ON f.id = p.forderung_id JOIN kontoumsatz u ON u.id = p.kontoumsatz_id
                     WHERE p.id = NEW.zahlung_id AND p.aufgehoben_am IS NULL AND f.schuldner_partner_id = z.partner_id
                       AND p.betrag::numeric = NEW.betrag::numeric AND u.buchungstag = NEW.datum) THEN
                    RAISE EXCEPTION 'Bestätigt wird nur, was zugeflossen und nicht zurückgebucht ist (I29).' USING ERRCODE = 'check_violation';
                END IF;
                IF z.art = 'sach' AND EXISTS (SELECT FROM zuwendungsbestaetigung_position WHERE zuwendungsbestaetigung_id = z.id) THEN
                    RAISE EXCEPTION 'Sachspenden werden nur einzeln nach eigenem Muster bestätigt (I49).' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT z.zeitraum @> NEW.datum THEN
                    RAISE EXCEPTION 'Die Zuwendung liegt nicht im Zeitraum der Bestätigung.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER zuwendungsbestaetigung_position_pruefen BEFORE INSERT ON zuwendungsbestaetigung_position FOR EACH ROW EXECUTE FUNCTION pruefe_zuwendungsposition();
        SQL);

        foreach (['freistellungsbescheid', 'spendenvereinbarung', 'spendenvereinbarung_zustand', 'spende', 'zuwendungsbestaetigung', 'zuwendungsbestaetigung_position'] as $t) {
            Protokoll::fuehren($t);
        }
        Rechte::anfuegen('freistellungsbescheid', 'spendenvereinbarung', 'spende', 'zuwendungsbestaetigung', 'zuwendungsbestaetigung_position');
        Rechte::schreiben('spendenvereinbarung_zustand');
        Abschluss::spalten('spende', ['storniert_am', 'storniert_von', 'storno_grund']);
        Abschluss::spalten('zuwendungsbestaetigung', ['storniert_am', 'storniert_von', 'storno_grund']);
        // Die Anzeige beim Finanzamt kann nach dem Bescheid kommen
        Abschluss::spalten('freistellungsbescheid', ['anzeige_am']);

        DB::insert(
            'insert into dokumentklasse (schluessel, bezeichnung, bereich, recht_sehen, aufbewahrungsklasse, extern_ausgeschlossen, reihenfolge)
             values (?, ?, ?, ?, ?, ?, (select max(reihenfolge) + 1 from dokumentklasse))',
            ['zuwendungsbestaetigung', 'Zuwendungsbestätigung', 'Finanzen', 'kassenbuch_einzeln_sehen', 'buchungsbeleg', false],
        );
    }
};

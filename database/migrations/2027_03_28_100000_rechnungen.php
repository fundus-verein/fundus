<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ausgangsrechnungen (Fachkonzept 7.9, 5.4.3; I22).
 *
 *   leistungsart(_zustand)         was außer Beiträgen berechnet wird, mit Steuersatz und Buchungskategorie
 *   leistungsvereinbarung(_zustand) wiederkehrende Leistung, Grundlage des Rechnungslaufs
 *   rechnung, rechnung_position     unveränderlich; Korrektur nur als Stornorechnung
 *
 * Die Forderung der Rechnung ist eine gewöhnliche Forderung ohne Beitragsart (entstehungsgrund „rechnung“), damit
 * Zahlungsabgleich, Konto und Mahnung wie bei Beiträgen greifen. I22: Nummern je Geschäftsjahr lückenlos, prüft der
 * Trigger rechnung_pruefen (nächste Nummer unter Sperre).
 *
 * Nebenbei berichtigt: Zuwendungsbestätigungen nehmen nur Zahlungen auf Beiträge, nicht auf Gebühren oder Rechnungen.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE forderung ALTER COLUMN beitragsart_id DROP NOT NULL;
            ALTER TABLE forderung ADD CONSTRAINT forderung_beitragsart_ausser_rechnung CHECK ((entstehungsgrund = 'rechnung') = (beitragsart_id IS NULL));

            -- Keine Geldbeträge, darum eigene Domänen neben betrag (E-44)
            CREATE DOMAIN prozentsatz AS numeric(5,2) CHECK (VALUE >= 0 AND VALUE <= 100);
            CREATE DOMAIN menge AS numeric(12,2) CHECK (VALUE <> 0);

            CREATE TABLE leistungsart (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                kategorie   text        NOT NULL CHECK (kategorie IN ('sponsoring', 'anzeige', 'standgebuehr', 'verkauf', 'weiterbelastung', 'sonstiges')),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            );
            COMMENT ON TABLE leistungsart IS 'Beiträge: was außer Beiträgen berechnet wird (Anker)';
            CREATE TABLE leistungsart_zustand (
                id                   bigint       GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                leistungsart_id      bigint       NOT NULL REFERENCES leistungsart (id),
                gueltig              daterange    NOT NULL,
                bezeichnung          text         NOT NULL CHECK (btrim(bezeichnung) <> ''),
                buchungskategorie_id bigint       REFERENCES buchungskategorie (id),
                steuersatz           prozentsatz  NOT NULL,
                steuerhinweis        text         CHECK (btrim(steuerhinweis) <> ''),
                CONSTRAINT leistungsart_zustand_befreiung CHECK (steuersatz > 0 OR steuerhinweis IS NOT NULL),
                CONSTRAINT leistungsart_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT leistungsart_zustand_ohne_ueberschneidung UNIQUE (leistungsart_id, gueltig WITHOUT OVERLAPS)
            );
            COMMENT ON TABLE leistungsart_zustand IS 'Beiträge: Leistungsart im Zeitverlauf mit Steuersatz';

            CREATE TABLE leistungsvereinbarung (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id      bigint      NOT NULL REFERENCES partner (id),
                leistungsart_id bigint      NOT NULL REFERENCES leistungsart (id),
                angelegt_am     timestamptz NOT NULL DEFAULT now()
            );
            COMMENT ON TABLE leistungsvereinbarung IS 'Beiträge: wiederkehrende Leistung, z. B. Sponsoringvertrag (Anker)';
            CREATE TABLE leistungsvereinbarung_zustand (
                id                       bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                leistungsvereinbarung_id bigint    NOT NULL REFERENCES leistungsvereinbarung (id),
                gueltig                  daterange NOT NULL,
                betrag                   betrag    NOT NULL CHECK (betrag > 0),
                beschreibung             text      NOT NULL CHECK (btrim(beschreibung) <> ''),
                leitweg_id               text,
                CONSTRAINT leistungsvereinbarung_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT leistungsvereinbarung_zustand_ohne_ueberschneidung UNIQUE (leistungsvereinbarung_id, gueltig WITHOUT OVERLAPS)
            );
            COMMENT ON TABLE leistungsvereinbarung_zustand IS 'Beiträge: Jahresbetrag und Beschreibung einer Leistungsvereinbarung im Zeitverlauf';

            CREATE TABLE rechnung (
                id                       bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                geschaeftsjahr_id        bigint      NOT NULL REFERENCES geschaeftsjahr (id),
                lfd                      integer     NOT NULL CHECK (lfd > 0),
                nummer                   text        NOT NULL UNIQUE,
                partner_id               bigint      NOT NULL REFERENCES partner (id),
                empfaenger               jsonb       NOT NULL,
                rechnungsdatum           date        NOT NULL,
                leistungszeitraum        daterange   NOT NULL CHECK (NOT isempty(leistungszeitraum) AND NOT lower_inf(leistungszeitraum) AND NOT upper_inf(leistungszeitraum)),
                faellig_am               date,
                steuerstatus             text        NOT NULL CHECK (steuerstatus IN ('kleinunternehmer', 'regelbesteuert')),
                netto                    betrag      NOT NULL,
                steuer                   betrag      NOT NULL,
                brutto                   betrag      NOT NULL,
                leitweg_id               text,
                leistungsvereinbarung_id bigint      REFERENCES leistungsvereinbarung (id),
                forderung_id             bigint      UNIQUE REFERENCES forderung (id),
                storno_von               bigint      UNIQUE REFERENCES rechnung (id),
                storno_grund             text        CHECK (btrim(storno_grund) <> ''),
                dokument_id              bigint      NOT NULL UNIQUE REFERENCES dokument (id),
                xml_dokument_id          bigint      NOT NULL UNIQUE REFERENCES dokument (id),
                erstellt_von             bigint      NOT NULL REFERENCES users (id),
                erstellt_am              timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT rechnung_lfd_eindeutig UNIQUE (geschaeftsjahr_id, lfd),
                CONSTRAINT rechnung_summe CHECK (brutto = netto + steuer),
                CONSTRAINT rechnung_kleinunternehmer CHECK (steuerstatus <> 'kleinunternehmer' OR steuer = 0),
                CONSTRAINT rechnung_storno CHECK ((storno_von IS NULL) = (storno_grund IS NULL) AND (storno_von IS NULL) = (forderung_id IS NOT NULL) AND (storno_von IS NULL) = (faellig_am IS NOT NULL)
                    AND (storno_von IS NULL) = (brutto > 0))
            );
            COMMENT ON TABLE rechnung IS 'Beiträge: Ausgangsrechnungen und Stornorechnungen, unveränderlich (I22)';
            CREATE INDEX rechnung_vereinbarung_index ON rechnung (leistungsvereinbarung_id);
            CREATE TABLE rechnung_position (
                id              bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                rechnung_id     bigint        NOT NULL REFERENCES rechnung (id),
                nr              integer       NOT NULL CHECK (nr > 0),
                leistungsart_id bigint        NOT NULL REFERENCES leistungsart (id),
                text            text          NOT NULL CHECK (btrim(text) <> ''),
                menge           menge         NOT NULL,
                einzelpreis     betrag        NOT NULL,
                steuersatz      prozentsatz   NOT NULL,
                steuerhinweis   text,
                netto           betrag        NOT NULL,
                CONSTRAINT rechnung_position_nr_eindeutig UNIQUE (rechnung_id, nr)
            );
            COMMENT ON TABLE rechnung_position IS 'Beiträge: Position einer Rechnung mit Steuersatz';

            CREATE FUNCTION rechnung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('rechnungsnummer'), NEW.geschaeftsjahr_id::integer);
                IF NEW.lfd <> 1 + coalesce((SELECT max(lfd) FROM rechnung WHERE geschaeftsjahr_id = NEW.geschaeftsjahr_id), 0) THEN
                    RAISE EXCEPTION 'Rechnungsnummern sind je Geschäftsjahr fortlaufend und lückenlos (I22).' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT FROM geschaeftsjahr WHERE id = NEW.geschaeftsjahr_id AND zeitraum @> NEW.rechnungsdatum) THEN
                    RAISE EXCEPTION 'Das Rechnungsdatum liegt nicht im Geschäftsjahr.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.storno_von IS NOT NULL AND NOT EXISTS (SELECT FROM rechnung r WHERE r.id = NEW.storno_von AND r.storno_von IS NULL AND r.partner_id = NEW.partner_id
                       AND r.netto::numeric = -NEW.netto::numeric AND r.steuer::numeric = -NEW.steuer::numeric) THEN
                    RAISE EXCEPTION 'Eine Stornorechnung hebt genau eine Rechnung in voller Höhe auf (I22).' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.forderung_id IS NOT NULL AND NOT EXISTS (SELECT FROM forderung f WHERE f.id = NEW.forderung_id AND f.entstehungsgrund = 'rechnung'
                       AND f.schuldner_partner_id = NEW.partner_id AND f.betrag::numeric = NEW.brutto::numeric) THEN
                    RAISE EXCEPTION 'Rechnung und Forderung passen nicht zusammen.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER rechnung_pruefen BEFORE INSERT ON rechnung FOR EACH ROW EXECUTE FUNCTION rechnung_pruefen();

            -- I29: nur Zahlungen auf Beiträge sind Zuwendungen, keine Gebühren und Rechnungen
            CREATE FUNCTION pruefe_zuwendung_nur_beitrag() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.zahlung_id IS NOT NULL AND NOT EXISTS (SELECT FROM zahlung z JOIN forderung f ON f.id = z.forderung_id
                       WHERE z.id = NEW.zahlung_id AND f.entstehungsgrund IN ('beitragslauf', 'aufnahme', 'korrektur')) THEN
                    RAISE EXCEPTION 'Bestätigt werden nur Mitgliedsbeiträge, keine Gebühren, Umlagen oder Rechnungen (I29).' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER zuwendungsbestaetigung_position_nur_beitrag BEFORE INSERT ON zuwendungsbestaetigung_position FOR EACH ROW EXECUTE FUNCTION pruefe_zuwendung_nur_beitrag();
        SQL);
        foreach (['leistungsart', 'leistungsart_zustand', 'leistungsvereinbarung', 'leistungsvereinbarung_zustand', 'rechnung', 'rechnung_position'] as $t) {
            Protokoll::fuehren($t);
        }
        Rechte::anfuegen('leistungsart', 'leistungsvereinbarung', 'rechnung', 'rechnung_position');
        Rechte::schreiben('leistungsart_zustand', 'leistungsvereinbarung_zustand');
        foreach (['rechnung', 'rechnung_position'] as $t) {
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON {$t} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
        }
        DB::insert(
            'insert into dokumentklasse (schluessel, bezeichnung, bereich, recht_sehen, aufbewahrungsklasse, extern_ausgeschlossen, reihenfolge)
             values (?, ?, ?, ?, ?, ?, (select max(reihenfolge) + 1 from dokumentklasse))',
            ['ausgangsrechnung', 'Ausgangsrechnung', 'Finanzen', 'kassenbuch_einzeln_sehen', 'buchungsbeleg', false],
        );
    }
};

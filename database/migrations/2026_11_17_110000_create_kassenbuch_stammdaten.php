<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Stammdaten des Kassenbuchs (Fachkonzept 5.4.11, 10.5, 10.8, 10.9).
 *
 * Was hier entsteht, braucht schon die Kassenbuch-Vorlage 2027 (Weg C, E-19):
 * Geldkonten, Sphären, Buchungskategorien, Aufteilungsschlüssel, Geschäftsjahre mit
 * Eröffnungssalden und der Belegnummernkreis. Buchungen selbst kommen später.
 *
 * Muster "Anker + Zustand" (Fachkonzept 5.3): Der Anker (z. B. geldkonto) trägt nur, was sich
 * nie ändert, und die Identität. Der Zustand (z. B. geldkonto_zustand) trägt alles, was sich mit
 * "gilt ab" ändern darf, als Zeitreihe ohne Überschneidungen. So bleibt nachvollziehbar, wie ein
 * Konto oder eine Kategorie am Tag einer Buchung hieß und welche Sphäre sie vorschlug.
 *
 * Bezeichnungen sind je Tag eindeutig (UNIQUE ... WITHOUT OVERLAPS). Das braucht die
 * Excel-Vorlage: Dort stehen Geldkonto, Kategorie und Schlüssel als Text in Auswahllisten,
 * und beim Einlesen muss jeder Text eindeutig auf genau einen Eintrag zeigen.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->sphaeren();
        $this->geldkonten();
        $this->aufteilungsschluessel();
        $this->buchungskategorien();
        $this->geschaeftsjahre();
    }

    /**
     * Die steuerlichen Sphären sind gesetzlich vorgegeben (§§ 14, 64 bis 68 AO) und deshalb ein
     * fester Katalog: nicht löschbar, nicht erweiterbar (Fachkonzept 10.5). Das ist eine der wenigen
     * fachlichen Festlegungen im Code; die Anwendung darf die Tabelle nur lesen.
     */
    private function sphaeren(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE sphaere (
                schluessel   text     PRIMARY KEY,   -- Kennung im Code, z. B. "ideell"
                bezeichnung  text     NOT NULL UNIQUE,
                steuerlich   boolean  NOT NULL,      -- echte Sphäre (true) oder technische Kennzeichnung (false)
                reihenfolge  smallint NOT NULL UNIQUE
            )
        SQL);

        // Eingespielt vor dem Anschluss an das Protokoll: Der Katalog kommt mit der Software,
        // seine Herkunft ist diese Migration.
        DB::table('sphaere')->insert([
            ['schluessel' => 'ideell', 'bezeichnung' => 'Ideeller Bereich', 'steuerlich' => true, 'reihenfolge' => 1],
            ['schluessel' => 'vermoegensverwaltung', 'bezeichnung' => 'Vermögensverwaltung', 'steuerlich' => true, 'reihenfolge' => 2],
            ['schluessel' => 'zweckbetrieb', 'bezeichnung' => 'Zweckbetrieb', 'steuerlich' => true, 'reihenfolge' => 3],
            ['schluessel' => 'wirtschaftlich', 'bezeichnung' => 'Wirtschaftlicher Geschäftsbetrieb', 'steuerlich' => true, 'reihenfolge' => 4],
            // Geldtransfer zwischen eigenen Konten: keine Einnahme, keine Ausgabe
            ['schluessel' => 'neutral', 'bezeichnung' => 'Neutral (Geldtransfer)', 'steuerlich' => false, 'reihenfolge' => 5],
            // Fremdes Geld, das nur durch die Kasse läuft (Pfand, Fehlüberweisung)
            ['schluessel' => 'durchlaufend', 'bezeichnung' => 'Durchlaufender Posten', 'steuerlich' => false, 'reihenfolge' => 6],
        ]);

        Protokoll::fuehren('sphaere', 'schluessel');
        Rechte::lesen('sphaere');
    }

    private function geldkonten(): void
    {
        // Die Kontoart ändert sich nie (ein Girokonto wird nicht zur Barkasse) und steuert
        // Verhalten, z. B. "Barkasse darf nicht negativ werden" (I48). Darum steht sie im Anker.
        DB::statement(<<<'SQL'
            CREATE TABLE geldkonto (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                kontoart    text        NOT NULL CHECK (kontoart IN ('Girokonto', 'Tagesgeld', 'Kündigungsgeld', 'Barkasse', 'Zahlungsdienst', 'Verrechnungskonto')),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE geldkonto_zustand (
                id                    bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                geldkonto_id          bigint    NOT NULL REFERENCES geldkonto (id),
                gueltig               daterange NOT NULL,
                bezeichnung           text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                iban                  text      CHECK (iban ~ '^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$'),  -- ohne Leerzeichen
                bic                   text,
                bank                  text,
                kuendigungsfrist_tage integer   CHECK (kuendigungsfrist_tage > 0),
                auszugsformat         text,     -- Dateiformat der Kontoauszüge; leer = Vorgabe aus den Vereinsparametern
                CONSTRAINT geldkonto_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT geldkonto_zustand_ohne_ueberschneidung UNIQUE (geldkonto_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT geldkonto_bezeichnung_eindeutig UNIQUE (bezeichnung, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('geldkonto');
        Protokoll::fuehren('geldkonto_zustand');
        Rechte::schreiben('geldkonto', 'geldkonto_zustand');
    }

    /**
     * Aufteilungsschlüssel: Anteile je Sphäre in Prozent, z. B. "Fest": 60 % wirtschaftlich,
     * 40 % ideell. Die Anteile stehen als JSON im Zustand ({"wirtschaftlich": 60, "ideell": 40}),
     * damit ein neuer Stand mit "gilt ab" eine einzige Zeile ist. Die Prüfung übernimmt ein
     * Trigger: nur echte Sphären, jeder Anteil größer 0, Summe genau 100.
     */
    private function aufteilungsschluessel(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE aufteilungsschluessel (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE aufteilungsschluessel_zustand (
                id                       bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                aufteilungsschluessel_id bigint    NOT NULL REFERENCES aufteilungsschluessel (id),
                gueltig                  daterange NOT NULL,
                bezeichnung              text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                anteile                  jsonb     NOT NULL,
                CONSTRAINT aufteilungsschluessel_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT aufteilungsschluessel_zustand_ohne_ueberschneidung UNIQUE (aufteilungsschluessel_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT aufteilungsschluessel_bezeichnung_eindeutig UNIQUE (bezeichnung, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_anteile() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                eintrag record;
                summe   numeric := 0;
            BEGIN
                IF jsonb_typeof(NEW.anteile) <> 'object' OR NEW.anteile = '{}'::jsonb THEN
                    RAISE EXCEPTION 'Aufteilungsschlüssel „%“: Anteile fehlen.', NEW.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                FOR eintrag IN SELECT key, value FROM jsonb_each(NEW.anteile) LOOP
                    IF NOT EXISTS (SELECT 1 FROM sphaere WHERE schluessel = eintrag.key AND steuerlich) THEN
                        RAISE EXCEPTION 'Aufteilungsschlüssel „%“: „%“ ist keine steuerliche Sphäre.', NEW.bezeichnung, eintrag.key
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF jsonb_typeof(eintrag.value) <> 'number' OR (eintrag.value)::numeric <= 0
                       OR scale((eintrag.value)::numeric) > 2 THEN
                        RAISE EXCEPTION 'Aufteilungsschlüssel „%“: Anteil für „%“ muss eine Zahl über 0 mit höchstens 2 Nachkommastellen sein.', NEW.bezeichnung, eintrag.key
                            USING ERRCODE = 'check_violation';
                    END IF;
                    summe := summe + (eintrag.value)::numeric;
                END LOOP;
                IF summe <> 100 THEN
                    RAISE EXCEPTION 'Aufteilungsschlüssel „%“: Die Anteile ergeben % %%, nicht 100 %%.', NEW.bezeichnung, summe
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER pruefe_anteile
                BEFORE INSERT OR UPDATE OF anteile ON aufteilungsschluessel_zustand
                FOR EACH ROW EXECUTE FUNCTION pruefe_anteile();
        SQL);

        Protokoll::fuehren('aufteilungsschluessel');
        Protokoll::fuehren('aufteilungsschluessel_zustand');
        Rechte::schreiben('aufteilungsschluessel', 'aufteilungsschluessel_zustand');
    }

    /**
     * Buchungskategorie (Fachkonzept 5.4.11, 10.5): Sie schlägt beim Buchen ENTWEDER eine
     * Standard-Sphäre ODER einen Standard-Aufteilungsschlüssel vor. Der Vorschlag ist zeitabhängig;
     * die Buchungszeile übernimmt ihn später als Momentaufnahme und bleibt händisch änderbar.
     */
    private function buchungskategorien(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE buchungskategorie (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE buchungskategorie_zustand (
                id                                bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                buchungskategorie_id              bigint    NOT NULL REFERENCES buchungskategorie (id),
                gueltig                           daterange NOT NULL,
                bezeichnung                       text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                richtung                          text      NOT NULL CHECK (richtung IN ('Einnahme', 'Ausgabe', 'beides')),
                standard_sphaere                  text      REFERENCES sphaere (schluessel),
                standard_aufteilungsschluessel_id bigint    REFERENCES aufteilungsschluessel (id),
                -- genau einer von beiden (Fachkonzept 5.4.11: "Standard-Sphäre* oder Standard-Aufteilungsschlüssel")
                CONSTRAINT buchungskategorie_ein_vorschlag CHECK (num_nonnulls(standard_sphaere, standard_aufteilungsschluessel_id) = 1),
                CONSTRAINT buchungskategorie_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT buchungskategorie_zustand_ohne_ueberschneidung UNIQUE (buchungskategorie_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT buchungskategorie_bezeichnung_eindeutig UNIQUE (bezeichnung, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('buchungskategorie');
        Protokoll::fuehren('buchungskategorie_zustand');
        Rechte::schreiben('buchungskategorie', 'buchungskategorie_zustand');
    }

    /**
     * Geschäftsjahr, Eröffnungssalden und Belegnummernkreis (Fachkonzept 10.6, 10.8).
     */
    private function geschaeftsjahre(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE geschaeftsjahr (
                id          bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                bezeichnung text      NOT NULL UNIQUE,   -- "2027" oder bei abweichendem Geschäftsjahr "2027/28"
                zeitraum    daterange NOT NULL,
                status      text      NOT NULL DEFAULT 'offen' CHECK (status IN ('offen', 'in Prüfung', 'abgeschlossen')),
                CONSTRAINT geschaeftsjahr_begrenzt CHECK (NOT lower_inf(zeitraum) AND NOT upper_inf(zeitraum) AND NOT isempty(zeitraum)),
                -- Geschäftsjahre überschneiden sich nie
                CONSTRAINT geschaeftsjahr_ohne_ueberschneidung EXCLUDE USING gist (zeitraum WITH &&)
            )
        SQL);

        // Eröffnungssaldo: Bestand je Geldkonto zu Beginn des ERSTEN Geschäftsjahres in Fundus
        // (beim Beispielverein zum 31.12.2026). Spätere Anfangsbestände werden nicht erfasst,
        // sondern aus dem Vorjahr abgeleitet.
        DB::statement(<<<'SQL'
            CREATE TABLE eroeffnungssaldo (
                geschaeftsjahr_id bigint        NOT NULL REFERENCES geschaeftsjahr (id),
                geldkonto_id      bigint        NOT NULL REFERENCES geldkonto (id),
                betrag            numeric(14,2) NOT NULL,
                nachweis          text          NOT NULL CHECK (btrim(nachweis) <> ''),  -- z. B. "Kontoauszug 12/2026, Blatt 4"
                PRIMARY KEY (geschaeftsjahr_id, geldkonto_id)
            )
        SQL);

        // Belegnummernkreis: je Geschäftsjahr fortlaufend und lückenlos (I20). Das Format wird beim
        // Anlegen des Jahres aus dem Vereinsparameter übernommen (Momentaufnahme), damit sich
        // innerhalb eines Jahres nie das Muster ändert.
        DB::statement(<<<'SQL'
            CREATE TABLE belegnummernkreis (
                geschaeftsjahr_id bigint  PRIMARY KEY REFERENCES geschaeftsjahr (id),
                format            text    NOT NULL,
                letzte_nummer     integer NOT NULL DEFAULT 0 CHECK (letzte_nummer >= 0)
            )
        SQL);

        // Eine Nummer wird nie zurückgegeben: letzte_nummer darf nur steigen.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION belegnummer_nur_steigend() RETURNS trigger
            LANGUAGE plpgsql
            AS $$
            BEGIN
                IF NEW.letzte_nummer < OLD.letzte_nummer THEN
                    RAISE EXCEPTION 'Belegnummern werden nie zurückgegeben (I20).' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.format IS DISTINCT FROM OLD.format AND OLD.letzte_nummer > 0 THEN
                    RAISE EXCEPTION 'Das Belegnummernformat eines Jahres ist fest, sobald eine Nummer vergeben ist.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER belegnummer_nur_steigend
                BEFORE UPDATE ON belegnummernkreis
                FOR EACH ROW EXECUTE FUNCTION belegnummer_nur_steigend();
        SQL);

        Protokoll::fuehren('geschaeftsjahr');
        Protokoll::fuehren('eroeffnungssaldo', 'geschaeftsjahr_id');
        Protokoll::fuehren('belegnummernkreis', 'geschaeftsjahr_id');

        // Ein Nummernkreis wird nie gelöscht; die Anwendung darf ihn anlegen und hochzählen.
        Rechte::schreiben('geschaeftsjahr', 'eroeffnungssaldo');
        Rechte::anfuegen('belegnummernkreis');
        DB::statement('GRANT UPDATE (letzte_nummer, format) ON belegnummernkreis TO '.Rechte::ANWENDUNG);
    }
};

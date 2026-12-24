<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Partner: Personen und Organisationen (Fachkonzept 5.4.1).
 *
 * „Partner“ statt „Person“, weil auch Schulen, Firmen und Vereine Mitglied, Spender oder
 * Antragsteller sein können. Mitgliedschaft, Beiträge, Mandate usw. zeigen später alle auf
 * den Partner (Anker), nie auf einen bestimmten Namen oder eine Anschrift (G1).
 *
 * Aufbau nach G1 und G2 (Anker + Merkmalsgruppen):
 *
 *   partner                   Anker: Partnernummer, Typ (Person/Organisation), beides unveränderlich
 *   personenname              Zustand: Anrede, Titel, Vorname, Nachname …     nur Personen
 *   personendaten             Zustand: Geburtsdatum, Sterbedatum               nur Personen
 *   organisationsname         Zustand: Name, Rechtsform, Registernummer        nur Organisationen
 *   anschrift (+ _zustand)    Anker je Anschriftenart, Zustand: Straße, PLZ, Ort …
 *   email_adresse (+ _zustand)  Anker je Adresse, Zustand: Adresse, bestätigt, unzustellbar
 *   telefonnummer (+ _zustand)  Anker je Nummer, Zustand: Nummer, Art
 *
 * Jede Merkmalsgruppe ist eine eigene Zeitreihe (gueltig = [ab, bis)), die Datenbank verhindert
 * Überschneidungen (UNIQUE … WITHOUT OVERLAPS, Kerninvariante 5.3 / I2). Anschrift, E-Mail und
 * Telefon sind eigene Anker, weil ein Partner mehrere davon haben kann, jede mit eigener
 * Geschichte (z. B. Wohnanschrift und abweichende Rechnungsanschrift).
 *
 * Später, mit eigenen PRs: Partnerbeziehungen (Ansprechpartner, gesetzlicher Vertreter),
 * Kommunikationsvorgaben, Einwilligungen, freie Merkmale, Gruppen, Zusammenführung.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->partner();
        $this->namenUndDaten();
        $this->anschrift();
        $this->emailUndTelefon();
        $this->passtZumTyp();
    }

    private function partner(): void
    {
        // Partnernummer: fachliche Nummer, die man nennen und auf Briefe drucken kann. Sie wird nie
        // wiederverwendet (I14); eine Sequenz vergibt sie, Lücken (z. B. nach Abbruch) sind erlaubt.
        // Die id bleibt der technische Schlüssel für alle Verweise.
        DB::statement(<<<'SQL'
            CREATE TABLE partner (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partnernummer bigint      NOT NULL UNIQUE,
                typ           text        NOT NULL CHECK (typ IN ('person', 'organisation')),
                angelegt_am   timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE SEQUENCE partnernummer_seq OWNED BY partner.partnernummer');
        DB::statement("ALTER TABLE partner ALTER COLUMN partnernummer SET DEFAULT nextval('partnernummer_seq')");

        // Der Anker ändert sich nie (G1): Typ und Nummer stehen fest. Die Anwendung darf nur anfügen.
        Protokoll::fuehren('partner');
        Rechte::anfuegen('partner');
    }

    private function namenUndDaten(): void
    {
        // Anrede: Frau, Herr oder keine (leer). Die Briefanrede ist nur gefüllt, wenn sie von der
        // Standardanrede abweicht („Liebe Familie Weber“), sonst wird sie aus Anrede und Name gebildet.
        DB::statement(<<<'SQL'
            CREATE TABLE personenname (
                id           bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id   bigint    NOT NULL REFERENCES partner (id),
                gueltig      daterange NOT NULL,
                anrede       text      CHECK (anrede IN ('Frau', 'Herr')),
                titel        text,
                vorname      text      NOT NULL CHECK (btrim(vorname) <> ''),
                nachname     text      NOT NULL CHECK (btrim(nachname) <> ''),
                namenszusatz text,
                briefanrede  text,
                CONSTRAINT personenname_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT personenname_ohne_ueberschneidung UNIQUE (partner_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        // Sterbedatum beendet den Partner nicht (die Geschichte bleibt), sperrt aber später
        // Kommunikation und Lastschriften (I11).
        DB::statement(<<<'SQL'
            CREATE TABLE personendaten (
                id           bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id   bigint    NOT NULL REFERENCES partner (id),
                gueltig      daterange NOT NULL,
                geburtsdatum date,
                sterbedatum  date,
                CONSTRAINT personendaten_lebenslauf CHECK (sterbedatum IS NULL OR geburtsdatum IS NULL OR sterbedatum >= geburtsdatum),
                CONSTRAINT personendaten_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT personendaten_ohne_ueberschneidung UNIQUE (partner_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE organisationsname (
                id             bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id     bigint    NOT NULL REFERENCES partner (id),
                gueltig        daterange NOT NULL,
                name           text      NOT NULL CHECK (btrim(name) <> ''),
                namenszusatz   text,
                rechtsform     text,
                registernummer text,
                CONSTRAINT organisationsname_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT organisationsname_ohne_ueberschneidung UNIQUE (partner_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        foreach (['personenname', 'personendaten', 'organisationsname'] as $tabelle) {
            Protokoll::fuehren($tabelle);
            Rechte::schreiben($tabelle);
        }
    }

    private function anschrift(): void
    {
        // Die Anschriftenart gehört zum Anker: Aus einer Wohnanschrift wird nie eine Rechnungsanschrift.
        DB::statement(<<<'SQL'
            CREATE TABLE anschrift (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id  bigint      NOT NULL REFERENCES partner (id),
                art         text        NOT NULL CHECK (art IN ('wohnanschrift', 'postanschrift', 'rechnungsanschrift')),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        // Land als ISO-3166-Kennung (DE, AT, CH …). Straße und Hausnummer getrennt, damit der Import
        // (6.5) und der Brief nach DIN 5008 sie sauber behandeln; Mannheimer Quadrate („Q 7“) sind
        // einfach eine Straße.
        DB::statement(<<<'SQL'
            CREATE TABLE anschrift_zustand (
                id            bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                anschrift_id  bigint    NOT NULL REFERENCES anschrift (id),
                gueltig       daterange NOT NULL,
                c_o           text,
                strasse       text,
                hausnummer    text,
                adresszusatz  text,
                plz           text,
                ort           text      NOT NULL CHECK (btrim(ort) <> ''),
                land          text      NOT NULL DEFAULT 'DE' CHECK (land ~ '^[A-Z]{2}$'),
                CONSTRAINT anschrift_plz_deutschland CHECK (land <> 'DE' OR plz ~ '^[0-9]{5}$'),
                CONSTRAINT anschrift_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT anschrift_zustand_ohne_ueberschneidung UNIQUE (anschrift_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('anschrift');
        Protokoll::fuehren('anschrift_zustand');
        Rechte::anfuegen('anschrift');
        Rechte::schreiben('anschrift_zustand');
    }

    private function emailUndTelefon(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE email_adresse (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id  bigint      NOT NULL REFERENCES partner (id),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        // Bewusst nur eine einfache Formprüfung: genau ein @, davor und danach etwas, kein Leerzeichen.
        // Ob die Adresse wirklich ankommt, zeigt erst die Bestätigung bzw. eine Unzustellbarkeit.
        DB::statement(<<<'SQL'
            CREATE TABLE email_adresse_zustand (
                id               bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                email_adresse_id bigint    NOT NULL REFERENCES email_adresse (id),
                gueltig          daterange NOT NULL,
                adresse          text      NOT NULL CHECK (adresse ~ '^[^@\s]+@[^@\s]+\.[^@\s]+$'),
                bestaetigt_am    date,
                unzustellbar_seit date,
                CONSTRAINT email_adresse_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT email_adresse_zustand_ohne_ueberschneidung UNIQUE (email_adresse_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE telefonnummer (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id  bigint      NOT NULL REFERENCES partner (id),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE telefonnummer_zustand (
                id               bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                telefonnummer_id bigint    NOT NULL REFERENCES telefonnummer (id),
                gueltig          daterange NOT NULL,
                nummer           text      NOT NULL CHECK (nummer ~ '^\+{0,1}[0-9][0-9 /()-]{3,}$'),
                art              text      CHECK (art IN ('mobil', 'fest')),
                CONSTRAINT telefonnummer_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT telefonnummer_zustand_ohne_ueberschneidung UNIQUE (telefonnummer_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        foreach (['email_adresse', 'telefonnummer'] as $anker) {
            Protokoll::fuehren($anker);
            Protokoll::fuehren($anker.'_zustand');
            Rechte::anfuegen($anker);
            Rechte::schreiben($anker.'_zustand');
        }
    }

    /**
     * Personenname und Personendaten nur für Personen, Organisationsname nur für Organisationen.
     * Der Typ steht im Anker; die Prüfung übernimmt ein Trigger, weil ein CHECK nicht in eine
     * andere Tabelle schauen kann.
     */
    private function passtZumTyp(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_partnertyp() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                erwartet text := TG_ARGV[0];
                typ      text;
            BEGIN
                SELECT p.typ INTO typ FROM partner p WHERE p.id = NEW.partner_id;
                IF typ IS DISTINCT FROM erwartet THEN
                    RAISE EXCEPTION '% gibt es nur für Partner vom Typ „%“ (Partner % ist „%“).',
                        TG_TABLE_NAME, erwartet, NEW.partner_id, coalesce(typ, '?')
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER personenname_typ BEFORE INSERT OR UPDATE OF partner_id ON personenname
                FOR EACH ROW EXECUTE FUNCTION pruefe_partnertyp('person');
            CREATE TRIGGER personendaten_typ BEFORE INSERT OR UPDATE OF partner_id ON personendaten
                FOR EACH ROW EXECUTE FUNCTION pruefe_partnertyp('person');
            CREATE TRIGGER organisationsname_typ BEFORE INSERT OR UPDATE OF partner_id ON organisationsname
                FOR EACH ROW EXECUTE FUNCTION pruefe_partnertyp('organisation');
        SQL);
    }
};

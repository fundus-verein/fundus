<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Antragsverwaltung, Teil 1: Anträge intern erfassen und bis zur Entscheidung bearbeiten
 * (Fachkonzept 5.4.7, 13.1 bis 13.6).
 *
 *   antragsart (+ _zustand)  Katalog: Projektförderung, Sachförderung, Kleinförderung, Sonstiges
 *   antrag (+ _zustand)      Anker mit Nummer, Antragsteller (Partner, auch Nichtmitglied), Art, Eingang;
 *                            Zustand: Antragsbetreuer und Empfängerart (in der Vorprüfung korrigierbar)
 *   antragsversion           Inhalt; jede inhaltliche Änderung ist eine neue Version (13.5)
 *   antragsstatus            Statusereignisse; aktueller Status = letztes Ereignis (13.4)
 *   antragsstatus_uebergang  erlaubte Wechsel, von einem Trigger geprüft
 *   rueckfrage (+ _antwort)  Rückfragen an den Antragsteller und ihre Antworten (13.5)
 *   antrag_notiz             interne Notizen, nie für den Antragsteller (eigene Tabelle, 5.4.7)
 *   antrag_entscheidung      Ergebnis mit Beschluss aus der Entscheidungsdatenbank (13.6, 12.4)
 *
 * Noch nicht: öffentliches Formular und Portal (15.3), Förderstufen und Fördertopf (13.8, 13.9),
 * Auszahlung und Verwendungsnachweis (13.7), Abstimmung in Fundus (12.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->antragsart();
        $this->antrag();
        $this->version();
        $this->status();
        $this->rueckfrage();
        $this->notiz();
        $this->entscheidung();
    }

    private function antragsart(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE antragsart (
                id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                schluessel text   NOT NULL UNIQUE CHECK (schluessel ~ '^[a-z_]+$')
            )
        SQL);
        DB::statement(<<<'SQL'
            CREATE TABLE antragsart_zustand (
                id            bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                antragsart_id bigint    NOT NULL REFERENCES antragsart (id),
                gueltig       daterange NOT NULL,
                bezeichnung   text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                reihenfolge   integer   NOT NULL DEFAULT 0,
                CONSTRAINT antragsart_zustand_ohne_ueberschneidung UNIQUE (antragsart_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        // Plattform-Vorgabe (13.2); der Verein ändert Bezeichnungen mit „gilt ab“
        foreach ([['projektfoerderung', 'Projektförderung', 1], ['sachfoerderung', 'Sachförderung', 2],
            ['kleinfoerderung', 'Kleinförderung', 3], ['sonstiges', 'Sonstiges Anliegen', 9]] as [$schluessel, $bezeichnung, $reihenfolge]) {
            $id = DB::selectOne('insert into antragsart (schluessel) values (?) returning id', [$schluessel])->id;
            DB::insert("insert into antragsart_zustand (antragsart_id, gueltig, bezeichnung, reihenfolge) values (?, daterange('2000-01-01', null), ?, ?)",
                [$id, $bezeichnung, $reihenfolge]);
        }

        Protokoll::fuehren('antragsart');
        Protokoll::fuehren('antragsart_zustand');
        Rechte::anfuegen('antragsart');
        Rechte::schreiben('antragsart_zustand');
    }

    private function antrag(): void
    {
        // Nummer wie bei Beschlüssen: fertiger Text nach Vereinsparameter, jahr/lfd lückenlos
        DB::statement(<<<'SQL'
            CREATE TABLE antrag (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nummer          text        NOT NULL UNIQUE,
                jahr            integer     NOT NULL,
                lfd             integer     NOT NULL CHECK (lfd > 0),
                antragsteller_id bigint     NOT NULL REFERENCES partner (id),
                antragsart_id   bigint      NOT NULL REFERENCES antragsart (id),
                eingang_am      date        NOT NULL,
                angelegt_von    bigint      REFERENCES users (id),
                CONSTRAINT antrag_lfd_eindeutig UNIQUE (jahr, lfd),
                CONSTRAINT antrag_jahr_passt CHECK (jahr = extract(year FROM eingang_am))
            )
        SQL);
        DB::statement('CREATE INDEX antrag_antragsteller_index ON antrag (antragsteller_id)');

        //   betreuer_id   Antragsbetreuer (13.6), ein Partner, in der Regel ein Vorstandsmitglied
        //   empfaengerart Pflichtangabe (13.9): Körperschaft/öffentliche Hand oder Einzelperson/Gruppe
        DB::statement(<<<'SQL'
            CREATE TABLE antrag_zustand (
                id            bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                antrag_id     bigint    NOT NULL REFERENCES antrag (id),
                gueltig       daterange NOT NULL,
                betreuer_id   bigint    REFERENCES partner (id),
                empfaengerart text      NOT NULL CHECK (empfaengerart IN ('koerperschaft', 'einzelperson_gruppe')),
                CONSTRAINT antrag_zustand_ohne_ueberschneidung UNIQUE (antrag_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('antrag');
        Protokoll::fuehren('antrag_zustand');
        Rechte::anfuegen('antrag');
        Rechte::schreiben('antrag_zustand');
    }

    private function version(): void
    {
        //   zeitraum  Zeitraum des Vorhabens, halboffen; leer = nicht angegeben
        //   betrag    beantragter Betrag; leer bei Sachförderung oder sonstigem Anliegen ohne Betrag
        DB::statement(<<<'SQL'
            CREATE TABLE antragsversion (
                id                bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                antrag_id         bigint        NOT NULL REFERENCES antrag (id),
                version           integer       NOT NULL CHECK (version > 0),
                titel             text          NOT NULL CHECK (btrim(titel) <> ''),
                beschreibung      text          NOT NULL CHECK (btrim(beschreibung) <> ''),
                zielgruppe        text,
                zeitraum          daterange     CHECK (zeitraum IS NULL OR (NOT isempty(zeitraum) AND NOT lower_inf(zeitraum))),
                betrag            numeric(12,2) CHECK (betrag IS NULL OR betrag > 0),
                finanzierungsplan text,
                eingereicht_am    date          NOT NULL,
                aenderungsgrund   text,
                erfasst_von       bigint        REFERENCES users (id),
                CONSTRAINT antragsversion_eindeutig UNIQUE (antrag_id, version),
                CONSTRAINT antragsversion_grund CHECK (version = 1 OR btrim(coalesce(aenderungsgrund, '')) <> '')
            )
        SQL);

        Protokoll::fuehren('antragsversion');
        Rechte::anfuegen('antragsversion');
    }

    private function status(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE antragsstatus_uebergang (
                von  text NOT NULL,
                nach text NOT NULL,
                PRIMARY KEY (von, nach)
            )
        SQL);

        // Lebenszyklus 13.4 bis zur Zusage; Auszahlung und Verwendungsnachweis folgen mit 13.7.
        // „neu“ steht für „noch kein Status“. Zurückziehen geht aus jedem offenen Status.
        $offen = ['eingereicht', 'in_vorpruefung', 'unvollstaendig', 'in_beratung', 'rueckfrage_offen', 'in_abstimmung', 'vertagt'];
        $uebergaenge = [
            ['neu', 'eingereicht'],
            ['eingereicht', 'in_vorpruefung'],
            ['in_vorpruefung', 'unvollstaendig'], ['in_vorpruefung', 'formal_abgelehnt'], ['in_vorpruefung', 'in_beratung'],
            ['unvollstaendig', 'in_vorpruefung'],
            ['in_beratung', 'rueckfrage_offen'], ['in_beratung', 'in_abstimmung'],
            ['rueckfrage_offen', 'in_beratung'],
            ['vertagt', 'in_beratung'],
            ['bewilligt', 'zusage_versandt'], ['teilbewilligt', 'zusage_versandt'],
        ];
        // Entscheiden aus der Beratung (Beschluss außerhalb von Fundus gefasst) oder aus der Abstimmung
        foreach (['in_beratung', 'in_abstimmung'] as $von) {
            foreach (['bewilligt', 'teilbewilligt', 'abgelehnt', 'vertagt'] as $nach) {
                $uebergaenge[] = [$von, $nach];
            }
        }
        foreach ($offen as $von) {
            $uebergaenge[] = [$von, 'zurueckgezogen'];
        }
        foreach ($uebergaenge as [$von, $nach]) {
            DB::insert('insert into antragsstatus_uebergang (von, nach) values (?, ?)', [$von, $nach]);
        }

        DB::statement(<<<'SQL'
            CREATE TABLE antragsstatus (
                id        bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                antrag_id bigint      NOT NULL REFERENCES antrag (id),
                status    text        NOT NULL CHECK (status IN ('eingereicht', 'in_vorpruefung', 'unvollstaendig', 'formal_abgelehnt',
                              'in_beratung', 'rueckfrage_offen', 'in_abstimmung', 'bewilligt', 'teilbewilligt', 'abgelehnt',
                              'vertagt', 'zusage_versandt', 'zurueckgezogen')),
                zeitpunkt timestamptz NOT NULL DEFAULT now(),
                durch     bigint      REFERENCES users (id),
                kommentar text,
                CONSTRAINT antragsstatus_begruendet CHECK (
                    status NOT IN ('formal_abgelehnt', 'zurueckgezogen') OR btrim(coalesce(kommentar, '')) <> '')
            )
        SQL);
        DB::statement('CREATE INDEX antragsstatus_antrag_index ON antragsstatus (antrag_id, id)');

        // Nur erlaubte Wechsel; die Reihenfolge der Ereignisse ist die der IDs. Sperre je Antrag, damit
        // zwei gleichzeitige Wechsel nicht beide vom selben Status ausgehen.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_antragsstatus() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                bisher text;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('antragsstatus'), NEW.antrag_id::int);
                SELECT status INTO bisher FROM antragsstatus WHERE antrag_id = NEW.antrag_id ORDER BY id DESC LIMIT 1;
                IF NOT EXISTS (SELECT 1 FROM antragsstatus_uebergang WHERE von = coalesce(bisher, 'neu') AND nach = NEW.status) THEN
                    RAISE EXCEPTION 'Ein Antrag im Status „%“ kann nicht auf „%“ wechseln.', coalesce(bisher, 'neu'), NEW.status
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER antragsstatus_pruefen BEFORE INSERT ON antragsstatus
                FOR EACH ROW EXECUTE FUNCTION pruefe_antragsstatus();
        SQL);

        Protokoll::fuehren('antragsstatus');
        Rechte::anfuegen('antragsstatus');
        Rechte::lesen('antragsstatus_uebergang');
    }

    private function rueckfrage(): void
    {
        // Eine Rückfrage ist beantwortet, sobald es eine Antwort gibt (13.5). Die Antwort erfasst bis
        // zum Portal die Verwaltung, mit dem Tag, an dem sie eingegangen ist.
        DB::statement(<<<'SQL'
            CREATE TABLE rueckfrage (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                antrag_id   bigint      NOT NULL REFERENCES antrag (id),
                frage       text        NOT NULL CHECK (btrim(frage) <> ''),
                gestellt_am date        NOT NULL,
                frist       date        CHECK (frist IS NULL OR frist >= gestellt_am),
                gestellt_von bigint     REFERENCES users (id),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE INDEX rueckfrage_antrag_index ON rueckfrage (antrag_id)');
        DB::statement(<<<'SQL'
            CREATE TABLE rueckfrage_antwort (
                id             bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                rueckfrage_id  bigint      NOT NULL REFERENCES rueckfrage (id),
                antwort        text        NOT NULL CHECK (btrim(antwort) <> ''),
                eingegangen_am date        NOT NULL,
                erfasst_von    bigint      REFERENCES users (id),
                angelegt_am    timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE INDEX rueckfrage_antwort_rueckfrage_index ON rueckfrage_antwort (rueckfrage_id)');

        Protokoll::fuehren('rueckfrage');
        Protokoll::fuehren('rueckfrage_antwort');
        Rechte::anfuegen('rueckfrage', 'rueckfrage_antwort');
    }

    private function notiz(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE antrag_notiz (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                antrag_id   bigint      NOT NULL REFERENCES antrag (id),
                text        text        NOT NULL CHECK (btrim(text) <> ''),
                autor       bigint      REFERENCES users (id),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE INDEX antrag_notiz_antrag_index ON antrag_notiz (antrag_id)');

        Protokoll::fuehren('antrag_notiz');
        Rechte::anfuegen('antrag_notiz');
    }

    private function entscheidung(): void
    {
        // Die Entscheidung bezieht sich auf eine bestimmte Version (13.5) und hat immer einen Beschluss
        // (auch eine Kleinförderung, 13.9). Bewilligt: Betrag Pflicht, teilbewilligt: kleiner als beantragt
        // (prüft der Dienst gegen die Version); abgelehnt: Begründung Pflicht.
        DB::statement(<<<'SQL'
            CREATE TABLE antrag_entscheidung (
                id                        bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                antrag_id                 bigint        NOT NULL REFERENCES antrag (id),
                antragsversion_id         bigint        NOT NULL REFERENCES antragsversion (id),
                beschluss_id              bigint        NOT NULL UNIQUE REFERENCES beschluss (id),
                ergebnis                  text          NOT NULL CHECK (ergebnis IN ('bewilligt', 'teilbewilligt', 'abgelehnt', 'vertagt')),
                betrag                    numeric(12,2) CHECK (betrag IS NULL OR betrag > 0),
                auflagen                  text,
                frist_verwendungsnachweis date,
                begruendung               text,
                CONSTRAINT antrag_entscheidung_betrag CHECK ((ergebnis IN ('bewilligt', 'teilbewilligt')) = (betrag IS NOT NULL)),
                CONSTRAINT antrag_entscheidung_ablehnung_begruendet CHECK (ergebnis <> 'abgelehnt' OR btrim(coalesce(begruendung, '')) <> '')
            )
        SQL);
        DB::statement('CREATE INDEX antrag_entscheidung_antrag_index ON antrag_entscheidung (antrag_id)');

        // Die Version gehört zum selben Antrag
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_antrag_entscheidung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM antragsversion WHERE id = NEW.antragsversion_id AND antrag_id = NEW.antrag_id) THEN
                    RAISE EXCEPTION 'Die Version gehört nicht zu diesem Antrag.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER antrag_entscheidung_pruefen BEFORE INSERT ON antrag_entscheidung
                FOR EACH ROW EXECUTE FUNCTION pruefe_antrag_entscheidung();
        SQL);

        Protokoll::fuehren('antrag_entscheidung');
        Rechte::anfuegen('antrag_entscheidung');
    }
};

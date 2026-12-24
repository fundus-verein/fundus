<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mitgliedschaft (Fachkonzept 5.4.2, 6.1–6.3).
 *
 *   mitgliedsart (+ _zustand)   Katalog des Vereins: Bezeichnung, stimmberechtigt, beitragspflichtig,
 *                               für wen erlaubt; alles mit „gilt ab“ (z. B. neue Bezeichnung ab 2028)
 *   mitgliedschaft              Anker: Mitgliedsnummer und Partner, beides unveränderlich
 *   mitgliedschaftsstatus       Zeitreihe: beantragt, abgelehnt, aktiv, ruhend, beendet (+ Grund)
 *   mitgliedsart_zuordnung      Zeitreihe: welche Mitgliedsart gilt (Wechsel ermäßigt → ordentlich)
 *
 * Warum ein eigener Anker und kein Merkmal des Partners: Mitgliedschaft ist eine Beziehung mit
 * eigenem Lebenszyklus. Beiträge, Mandate und das Mitgliedskonto hängen später an ihr. Nach einem
 * Austritt und Wiedereintritt gibt es eine zweite Mitgliedschaft am selben Partner, die alte bleibt
 * mit ihrer ganzen Geschichte unberührt.
 *
 * Später, mit eigenen Schritten: Ermäßigungsnachweis, Familienzugehörigkeit, Momentaufnahme der
 * Dokumente beim Beitritt (Satzung, Beitragsordnung …; braucht die Dokumentenverwaltung) und der
 * Ausschluss (braucht Beschlüsse und Anhörung, I54).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->mitgliedsart();
        $this->mitgliedschaft();
        $this->status();
        $this->artZuordnung();
        $this->eineMitgliedschaftJePartner();
    }

    private function mitgliedsart(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE mitgliedsart (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        // erlaubt_fuer: Ehrenmitglied nur für Personen, Fördermitglied evtl. nur für Organisationen.
        // nachweis_erforderlich: z. B. ermäßigt nur mit Schüler- oder Studienbescheinigung (kommt später).
        DB::statement(<<<'SQL'
            CREATE TABLE mitgliedsart_zustand (
                id                    bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mitgliedsart_id       bigint    NOT NULL REFERENCES mitgliedsart (id),
                gueltig               daterange NOT NULL,
                bezeichnung           text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                stimmberechtigt       boolean   NOT NULL,
                beitragspflichtig     boolean   NOT NULL,
                erlaubt_fuer          text      NOT NULL DEFAULT 'beide' CHECK (erlaubt_fuer IN ('person', 'organisation', 'beide')),
                nachweis_erforderlich boolean   NOT NULL DEFAULT false,
                CONSTRAINT mitgliedsart_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT mitgliedsart_zustand_ohne_ueberschneidung UNIQUE (mitgliedsart_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT mitgliedsart_bezeichnung_eindeutig UNIQUE (bezeichnung, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('mitgliedsart');
        Protokoll::fuehren('mitgliedsart_zustand');
        Rechte::schreiben('mitgliedsart', 'mitgliedsart_zustand');
    }

    private function mitgliedschaft(): void
    {
        // Mitgliedsnummer: eindeutig und nie wiederverwendet (6.3). Beim Import aus dem Altsystem
        // wird die bisherige Nummer übernommen (6.5); danach setzt der Import die Sequenz über die
        // höchste Nummer, damit neue Nummern oberhalb beginnen. Das Anzeigeformat ist ein
        // Vereinsparameter (mitgliedschaft.nummer_format), gespeichert wird nur die Zahl.
        DB::statement(<<<'SQL'
            CREATE TABLE mitgliedschaft (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mitgliedsnummer bigint      NOT NULL UNIQUE CHECK (mitgliedsnummer > 0),
                partner_id      bigint      NOT NULL REFERENCES partner (id),
                angelegt_am     timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE SEQUENCE mitgliedsnummer_seq OWNED BY mitgliedschaft.mitgliedsnummer');
        DB::statement("ALTER TABLE mitgliedschaft ALTER COLUMN mitgliedsnummer SET DEFAULT nextval('mitgliedsnummer_seq')");

        // Index auf den Fremdschlüssel: Die Partneransicht und die Prüfung „eine Mitgliedschaft je
        // Partner“ (unten) suchen die Mitgliedschaften eines Partners (docs/technik/datenmodell.md › Indizes).
        DB::statement('CREATE INDEX mitgliedschaft_partner_id_index ON mitgliedschaft (partner_id)');

        Protokoll::fuehren('mitgliedschaft');
        Rechte::anfuegen('mitgliedschaft');
        // Der Import muss die Sequenz über die höchste übernommene Nummer stellen dürfen (setval
        // braucht UPDATE); USAGE und SELECT gibt Rechte::anfuegen schon
        DB::statement('GRANT UPDATE ON SEQUENCE mitgliedsnummer_seq TO '.Rechte::ANWENDUNG);
    }

    private function status(): void
    {
        // Eintritt = erster Zustand „aktiv“. Eine Kündigung zum 31.12. ist ein Zustand
        // „beendet“ ab 01.01., erfasst am Tag des Eingangs (eingang_am).
        //   beendigungsgrund  nur und immer bei „beendet“
        //   eingang_am        Eingang des Kündigungsschreibens (nur bei Kündigung)
        //   bezug             woraus der Wechsel folgt, z. B. „Schreiben vom 12.09.2026“
        //   berufung_offen    nur bei Ausschluss (Berufung an die Mitgliederversammlung)
        DB::statement(<<<'SQL'
            CREATE TABLE mitgliedschaftsstatus (
                id                bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mitgliedschaft_id bigint    NOT NULL REFERENCES mitgliedschaft (id),
                gueltig           daterange NOT NULL,
                status            text      NOT NULL CHECK (status IN ('beantragt', 'abgelehnt', 'aktiv', 'ruhend', 'beendet')),
                beendigungsgrund  text      CHECK (beendigungsgrund IN ('kuendigung', 'ausschluss', 'tod', 'streichung')),
                eingang_am        date,
                bezug             text,
                berufung_offen    boolean   NOT NULL DEFAULT false,
                CONSTRAINT mitgliedschaftsstatus_grund_nur_bei_beendet CHECK ((status = 'beendet') = (beendigungsgrund IS NOT NULL)),
                CONSTRAINT mitgliedschaftsstatus_eingang_nur_bei_kuendigung CHECK (eingang_am IS NULL OR beendigungsgrund = 'kuendigung'),
                CONSTRAINT mitgliedschaftsstatus_berufung_nur_bei_ausschluss CHECK (NOT berufung_offen OR beendigungsgrund = 'ausschluss'),
                CONSTRAINT mitgliedschaftsstatus_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT mitgliedschaftsstatus_ohne_ueberschneidung UNIQUE (mitgliedschaft_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('mitgliedschaftsstatus');
        Rechte::schreiben('mitgliedschaftsstatus');
    }

    private function artZuordnung(): void
    {
        // Kein eigener Index auf mitgliedsart_id: Fremdschlüssel auf einen kleinen Katalog
        // (Begründung in docs/technik/datenmodell.md › Indizes).
        DB::statement(<<<'SQL'
            CREATE TABLE mitgliedsart_zuordnung (
                id                bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mitgliedschaft_id bigint    NOT NULL REFERENCES mitgliedschaft (id),
                gueltig           daterange NOT NULL,
                mitgliedsart_id   bigint    NOT NULL REFERENCES mitgliedsart (id),
                CONSTRAINT mitgliedsart_zuordnung_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT mitgliedsart_zuordnung_ohne_ueberschneidung UNIQUE (mitgliedschaft_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        Protokoll::fuehren('mitgliedsart_zuordnung');
        Rechte::schreiben('mitgliedsart_zuordnung');
    }

    /**
     * Ein Partner hat zur selben Zeit höchstens eine laufende Mitgliedschaft (5.4.2).
     *
     * „Laufend“ heißt beantragt, aktiv oder ruhend. Ein UNIQUE … WITHOUT OVERLAPS geht hier nicht,
     * weil der Partner im Anker steht und der Zeitraum im Status; deshalb ein Trigger, der beim
     * Schreiben eines laufenden Status nach einer anderen laufenden Mitgliedschaft desselben
     * Partners im selben Zeitraum sucht. Fehlercode wie bei einer Überschneidung (23P01), damit
     * die Oberfläche ihn als Regelverstoß meldet.
     */
    private function eineMitgliedschaftJePartner(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_eine_mitgliedschaft_je_partner() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                partner      bigint;
                andere       bigint;
            BEGIN
                IF NEW.status NOT IN ('beantragt', 'aktiv', 'ruhend') THEN
                    RETURN NEW;
                END IF;
                SELECT m.partner_id INTO partner FROM mitgliedschaft m WHERE m.id = NEW.mitgliedschaft_id;
                SELECT m.mitgliedsnummer INTO andere
                  FROM mitgliedschaft m
                  JOIN mitgliedschaftsstatus s ON s.mitgliedschaft_id = m.id
                 WHERE m.partner_id = partner
                   AND m.id <> NEW.mitgliedschaft_id
                   AND s.status IN ('beantragt', 'aktiv', 'ruhend')
                   AND s.gueltig && NEW.gueltig
                 LIMIT 1;
                IF andere IS NOT NULL THEN
                    RAISE EXCEPTION 'Der Partner hat in diesem Zeitraum schon eine laufende Mitgliedschaft (Nr. %). Ein Wiedereintritt geht erst nach deren Ende.', andere
                        USING ERRCODE = 'exclusion_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER mitgliedschaftsstatus_eine_je_partner
                AFTER INSERT OR UPDATE OF status, gueltig, mitgliedschaft_id ON mitgliedschaftsstatus
                FOR EACH ROW EXECUTE FUNCTION pruefe_eine_mitgliedschaft_je_partner();
        SQL);
    }
};

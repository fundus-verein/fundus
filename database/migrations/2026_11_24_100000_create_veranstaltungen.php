<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Veranstaltungen und Helferplanung (Fachkonzept 5.4.12, 14.2).
 *
 *   veranstaltung (+ _zustand)     Anker + Zustand: Titel, Art, Beginn/Ende, Ort, Verantwortlich,
 *                                  Zielgruppe, Anmeldung, Teilnehmergrenze. Verschiebung = Fortschreibung,
 *                                  Absage = Status mit Grund (5.4.12)
 *   veranstaltung_anmeldung        Anker: wer sich zu welcher Veranstaltung meldet (je Partner einmal)
 *   veranstaltung_anmeldung_ereignis  Status-Ereignisse (angemeldet, Warteliste, abgemeldet,
 *                                  teilgenommen) mit Personenzahl; es gilt das letzte Ereignis
 *   dienst (+ _zustand)            Helferdienst einer Veranstaltung mit Zeitfenster und Bedarf
 *   dienstzusage                   Ereignisse je Dienst und Helfer (zugesagt, abgesagt, erschienen)
 *
 * Bewusst noch nicht hier: Projekt (10.11, es gibt noch keine Projekttabelle), Zielgruppe „Gruppe“
 * (es gibt noch keine Gruppen), Einladung und Erinnerung (Kommunikations-Kern, Kapitel 11),
 * Anmeldung über Portal oder öffentlichen Link (Kapitel 15). Die Spalten kommen mit diesen Teilen.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rechte();
        $this->veranstaltung();
        $this->anmeldung();
        $this->dienst();
    }

    private function rechte(): void
    {
        // Rechtematrix 4.3, Zeile „Veranstaltung und Helferdienste planen“: Vorstand, Schriftführung,
        // Mitgliederverwaltung. Der Verein kann das in der Rechtematrix ändern (z. B. „Festausschuss“).
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'veranstaltungen_planen', 'Veranstaltungen und Helferdienste planen', 'schreiben', true,
                   'Vereinsleben', '4.3, 14.2', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'stellv_vorsitz', 'vorstand', 'schriftfuehrung', 'mitgliederverwaltung'] as $rolle) {
            DB::insert(
                "insert into rollenrecht (rolle, recht, gueltig) values (?, 'veranstaltungen_planen', daterange(null, null))",
                [$rolle],
            );
        }
    }

    private function veranstaltung(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE veranstaltung (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        // beginn/ende ohne Zeitzone: Ortszeit des Vereins, wie auf der Einladung.
        // bezeichnung ist der Titel (heißt so wegen AnkerMitZustand).
        // teilnehmergrenze zählt Personen (eine Anmeldung kann mehrere Personen umfassen).
        DB::statement(<<<'SQL'
            CREATE TABLE veranstaltung_zustand (
                id                     bigint       GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                veranstaltung_id       bigint       NOT NULL REFERENCES veranstaltung (id),
                gueltig                daterange    NOT NULL,
                bezeichnung            text         NOT NULL CHECK (btrim(bezeichnung) <> ''),
                art                    text         NOT NULL CHECK (art IN ('fest', 'benefiz', 'infoabend', 'arbeitseinsatz', 'sonstiges')),
                beginn                 timestamp(0) NOT NULL,
                ende                   timestamp(0) NOT NULL,
                ort                    text,
                verantwortlich_id      bigint       REFERENCES partner (id),
                zielgruppe             text         NOT NULL CHECK (zielgruppe IN ('oeffentlich', 'mitglieder')),
                anmeldung_erforderlich boolean      NOT NULL,
                teilnehmergrenze       integer      CHECK (teilnehmergrenze > 0),
                abgesagt               boolean      NOT NULL DEFAULT false,
                absagegrund            text,
                CONSTRAINT veranstaltung_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT veranstaltung_zustand_ohne_ueberschneidung UNIQUE (veranstaltung_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT veranstaltung_ende_nach_beginn CHECK (ende >= beginn),
                CONSTRAINT veranstaltung_grenze_nur_mit_anmeldung CHECK (teilnehmergrenze IS NULL OR anmeldung_erforderlich),
                CONSTRAINT veranstaltung_absage_begruendet CHECK (NOT abgesagt OR btrim(coalesce(absagegrund, '')) <> ''),
                CONSTRAINT veranstaltung_grund_nur_bei_absage CHECK (abgesagt OR absagegrund IS NULL)
            )
        SQL);

        Protokoll::fuehren('veranstaltung');
        Protokoll::fuehren('veranstaltung_zustand');
        Rechte::anfuegen('veranstaltung');
        Rechte::schreiben('veranstaltung_zustand');
    }

    private function anmeldung(): void
    {
        // Je Veranstaltung und Partner eine Anmeldung; erneutes Anmelden nach einer Abmeldung ist ein
        // neues Ereignis, keine zweite Anmeldung. Der eindeutige Schlüssel deckt auch die Suche nach
        // allen Anmeldungen einer Veranstaltung ab (führende Spalte).
        DB::statement(<<<'SQL'
            CREATE TABLE veranstaltung_anmeldung (
                id               bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                veranstaltung_id bigint      NOT NULL REFERENCES veranstaltung (id),
                partner_id       bigint      NOT NULL REFERENCES partner (id),
                angelegt_am      timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT veranstaltung_anmeldung_einmal UNIQUE (veranstaltung_id, partner_id)
            )
        SQL);

        // Ereignisse sind unveränderlich (5.3): ein Irrtum wird durch ein neues Ereignis berichtigt.
        // zeitpunkt kommt aus der Anwendung (now() der App), nicht aus der Datenbank.
        DB::statement(<<<'SQL'
            CREATE TABLE veranstaltung_anmeldung_ereignis (
                id           bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                anmeldung_id bigint      NOT NULL REFERENCES veranstaltung_anmeldung (id),
                status       text        NOT NULL CHECK (status IN ('angemeldet', 'warteliste', 'abgemeldet', 'teilgenommen')),
                personen     integer     NOT NULL CHECK (personen BETWEEN 1 AND 99),
                zeitpunkt    timestamptz NOT NULL,
                bemerkung    text
            )
        SQL);

        Protokoll::fuehren('veranstaltung_anmeldung');
        Protokoll::fuehren('veranstaltung_anmeldung_ereignis');
        Rechte::anfuegen('veranstaltung_anmeldung');
        Rechte::anfuegen('veranstaltung_anmeldung_ereignis');
    }

    private function dienst(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE dienst (
                id               bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                veranstaltung_id bigint      NOT NULL REFERENCES veranstaltung (id),
                angelegt_am      timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        // Kein eigener Index auf veranstaltung_id: wenige Dienste je Verein (datenmodell.md › Indizes)

        // bezeichnung z. B. „Kuchenstand“; das Zeitfenster steht in beginn/ende (14.2)
        DB::statement(<<<'SQL'
            CREATE TABLE dienst_zustand (
                id        bigint       GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                dienst_id bigint       NOT NULL REFERENCES dienst (id),
                gueltig   daterange    NOT NULL,
                bezeichnung text       NOT NULL CHECK (btrim(bezeichnung) <> ''),
                beginn    timestamp(0) NOT NULL,
                ende      timestamp(0) NOT NULL,
                benoetigt integer      NOT NULL CHECK (benoetigt BETWEEN 1 AND 999),
                CONSTRAINT dienst_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT dienst_zustand_ohne_ueberschneidung UNIQUE (dienst_id, gueltig WITHOUT OVERLAPS),
                CONSTRAINT dienst_ende_nach_beginn CHECK (ende > beginn)
            )
        SQL);

        // Zusagen sind Ereignisse: es gilt je Dienst und Helfer das letzte (5.4.12)
        DB::statement(<<<'SQL'
            CREATE TABLE dienstzusage (
                id         bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                dienst_id  bigint      NOT NULL REFERENCES dienst (id),
                partner_id bigint      NOT NULL REFERENCES partner (id),
                status     text        NOT NULL CHECK (status IN ('zugesagt', 'abgesagt', 'erschienen')),
                zeitpunkt  timestamptz NOT NULL,
                bemerkung  text
            )
        SQL);

        Protokoll::fuehren('dienst');
        Protokoll::fuehren('dienst_zustand');
        Protokoll::fuehren('dienstzusage');
        Rechte::anfuegen('dienst');
        Rechte::schreiben('dienst_zustand');
        Rechte::anfuegen('dienstzusage');
    }
};

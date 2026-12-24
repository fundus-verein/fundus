<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Inventar und Sachmittel im Vereinseigentum (Fachkonzept 10.15, Modell 5.4 „Inventargegenstand“).
 *
 *   inventargegenstand          Anker: Inventarnummer, Bezeichnung, Anschaffung (Datum, Wert, Buchung)
 *   inventargegenstand_zustand  Zeitreihe: Standort, Verbleib, „überlassen an“ (Partner), Leihvertrag,
 *                               vereinbarte Rückgabe; beim Abgang Begründung und Beschluss
 *   bestandsbestaetigung        jährliche Bestätigung des Leihnehmers, Rücklauf als Dokument
 *   bestandsbestaetigung_gegenstand  Momentaufnahme: welche Gegenstände bestätigt wurden, welche fehlten
 *   inventar_kein_gegenstand    Anschaffungsbuchungen, die bewusst nicht ins Inventar kommen (mit Grund)
 *   dokumentbezug.inventargegenstand_id  der Leihvertrag als Dokument am Gegenstand (über den DMS-Kern)
 *
 * Warum Standort und Verbleib eine Zeitreihe sind: „Wo stand der Beamer am 01.03.?“ und „Seit wann
 * hat die Grundschule Nord die Spielgeräte?“ sollen direkt beantwortbar sein (10.15).
 *
 * Nicht hier: Abschreibungen (keine Bilanz, Kapitel 20), Reservierungen (Kapitel 20), Verweis auf
 * Projekt und Bewilligung (kommen mit diesen Tabellen), Erlös eines Verkaufs (ist eine Buchung mit Sphäre).
 */
return new class extends Migration
{
    /** Verbleib, bei dem der Gegenstand bei einem Partner ist */
    private const BEIM_PARTNER = "('überlassen', 'verliehen')";

    /** Verbleib, mit dem der Gegenstand den Verein verlässt (Abgang) */
    private const ABGANG = "('ausgesondert', 'verkauft', 'verschenkt')";

    public function up(): void
    {
        $this->rechte();
        $this->gegenstand();
        $this->zustand();
        $this->bestandsbestaetigung();
        $this->keinInventar();
        $this->dokumentbezug();
    }

    /**
     * Eigene Rechte für das Inventar (Entscheidung 18.11.2026), in der Rechtematrix frei
     * vergebbar. Startwerte: sehen dürfen Vorstand, Kasse, Schriftführung und Kassenprüfung
     * (Nachweis für die Vermögensübersicht); pflegen dürfen Vorsitz, Kasse und Schriftführung.
     */
    private function rechte(): void
    {
        $rechte = [
            ['inventar_sehen', 'Inventar sehen', 'lesen', ['vorsitz', 'stellv_vorsitz', 'vorstand', 'kasse', 'schriftfuehrung', 'kassenpruefung']],
            ['inventar_pflegen', 'Inventar pflegen', 'schreiben', ['vorsitz', 'kasse', 'schriftfuehrung']],
        ];
        foreach ($rechte as [$schluessel, $bezeichnung, $art, $rollen]) {
            DB::insert(
                "INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
                 SELECT ?, ?, ?, true, 'Vereinsleben', '4.3, 10.15', max(reihenfolge) + 1 FROM recht",
                [$schluessel, $bezeichnung, $art],
            );
            foreach ($rollen as $rolle) {
                DB::insert('insert into rollenrecht (rolle, recht, gueltig) values (?, ?, daterange(null, null))', [$rolle, $schluessel]);
            }
        }
    }

    private function gegenstand(): void
    {
        // Inventarnummer: fortlaufend, nie wiederverwendet; angezeigt nach dem Vereinsparameter
        // inventar.nummer_format (wie die Mitgliedsnummer, 6.3). Bezeichnung und Anschaffung stehen
        // im Anker, weil sie sich fachlich nicht ändern; ein Tippfehler wird berichtigt (Korrektur
        // mit Begründung im Protokoll), deshalb darf die Anwendung genau diese Spalten ändern.
        // buchung_id: „angeschafft durch“ (Modell 5.4); leer z. B. bei Sachspende vor dem Kassenbuch.
        DB::statement(<<<'SQL'
            CREATE TABLE inventargegenstand (
                id                bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                inventarnummer    bigint        NOT NULL UNIQUE CHECK (inventarnummer > 0),
                bezeichnung       text          NOT NULL CHECK (btrim(bezeichnung) <> ''),
                anschaffungsdatum date          NOT NULL,
                anschaffungswert  numeric(14,2) NOT NULL CHECK (anschaffungswert >= 0),
                buchung_id        bigint        REFERENCES buchung (id),
                angelegt_am       timestamptz   NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE SEQUENCE inventarnummer_seq OWNED BY inventargegenstand.inventarnummer');
        DB::statement("ALTER TABLE inventargegenstand ALTER COLUMN inventarnummer SET DEFAULT nextval('inventarnummer_seq')");

        Protokoll::fuehren('inventargegenstand');
        Rechte::anfuegen('inventargegenstand');
        DB::statement('GRANT UPDATE (bezeichnung, anschaffungsdatum, anschaffungswert, buchung_id) ON inventargegenstand TO '.Rechte::ANWENDUNG);
    }

    /**
     * Verbleib (Modell 5.4): in Nutzung (beim Verein), überlassen (z. B. per Leihvertrag an die
     * Schule), verliehen (kurz an ein Mitglied, „verliehen an … bis …“), oder Abgang: ausgesondert,
     * verkauft, verschenkt.
     *
     * Regeln, die nie verletzt werden dürfen, prüft die Datenbank:
     *  - überlassen und verliehen nur mit Partner; in Nutzung und ausgesondert ohne
     *    (verkauft und verschenkt dürfen den Empfänger nennen)
     *  - Leihvertrag und vereinbarte Rückgabe nur, solange der Gegenstand bei einem Partner ist
     *  - ein Abgang hat immer eine Begründung (10.15) und ist der letzte Zustand: Er gilt offen,
     *    danach kommt nichts mehr. Ein irrtümlicher Abgang wird am selben Tag ersetzt (Korrektur).
     * Ob ein Beschluss nötig ist, hängt am Vereinsparameter inventar.abgang_beschluss_ab und prüft der
     * Dienst; die Datenbank sorgt nur dafür, dass ein Beschluss nur an einem Abgang steht.
     */
    private function zustand(): void
    {
        $beimPartner = self::BEIM_PARTNER;
        $abgang = self::ABGANG;

        DB::statement(<<<SQL
            CREATE TABLE inventargegenstand_zustand (
                id                    bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                inventargegenstand_id bigint    NOT NULL REFERENCES inventargegenstand (id),
                gueltig               daterange NOT NULL,
                standort              text      CHECK (btrim(standort) <> ''),
                verbleib              text      NOT NULL CHECK (verbleib IN ('in Nutzung', 'überlassen', 'verliehen', 'ausgesondert', 'verkauft', 'verschenkt')),
                partner_id            bigint    REFERENCES partner (id),
                leihvertrag_id        bigint    REFERENCES dokument (id),
                rueckgabe_bis         date,
                begruendung           text      CHECK (btrim(begruendung) <> ''),
                beschluss             text      CHECK (btrim(beschluss) <> ''),
                CONSTRAINT inventar_partner_beim_partner CHECK (verbleib NOT IN {$beimPartner} OR partner_id IS NOT NULL),
                CONSTRAINT inventar_partner_nicht_im_verein CHECK (verbleib NOT IN ('in Nutzung', 'ausgesondert') OR partner_id IS NULL),
                CONSTRAINT inventar_leihvertrag_beim_partner CHECK (leihvertrag_id IS NULL OR verbleib IN {$beimPartner}),
                CONSTRAINT inventar_rueckgabe_beim_partner CHECK (rueckgabe_bis IS NULL OR (verbleib IN {$beimPartner} AND rueckgabe_bis >= lower(gueltig))),
                CONSTRAINT inventar_abgang_begruendet CHECK ((verbleib IN {$abgang}) = (begruendung IS NOT NULL)),
                CONSTRAINT inventar_beschluss_nur_bei_abgang CHECK (beschluss IS NULL OR verbleib IN {$abgang}),
                CONSTRAINT inventar_abgang_endgueltig CHECK (verbleib NOT IN {$abgang} OR upper_inf(gueltig)),
                CONSTRAINT inventargegenstand_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT inventargegenstand_zustand_ohne_ueberschneidung UNIQUE (inventargegenstand_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        // „Seit wann hat die Grundschule Nord die Spielgeräte?“ und die Bestandsbestätigung suchen
        // die Gegenstände eines Partners (docs/technik/datenmodell.md › Indizes). Auf leihvertrag_id
        // kein Index: Es wird nie vom Dokument aus gesucht, sondern über dokumentbezug.
        DB::statement('CREATE INDEX inventargegenstand_zustand_partner_id_index ON inventargegenstand_zustand (partner_id)');

        Protokoll::fuehren('inventargegenstand_zustand');
        Rechte::schreiben('inventargegenstand_zustand');
    }

    /**
     * Jährliche Bestandsbestätigung (10.15, Schalter inventar.bestandsbestaetigung): Der Leihnehmer
     * bestätigt einmal im Jahr, dass die überlassenen Gegenstände vorhanden sind. Der Rücklauf ist
     * ein Dokument; welche Gegenstände bestätigt wurden und welche fehlten, wird als Momentaufnahme
     * festgehalten (G6), damit der Nachweis für Kassenprüfung und Vermögensübersicht auch dann
     * stimmt, wenn sich später Verbleib oder Bezeichnung ändern. Unveränderlich: nur anfügen.
     */
    private function bestandsbestaetigung(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE bestandsbestaetigung (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id    bigint      NOT NULL REFERENCES partner (id),
                jahr          integer     NOT NULL CHECK (jahr BETWEEN 2000 AND 2100),
                bestaetigt_am date        NOT NULL,
                dokument_id   bigint      NOT NULL REFERENCES dokument (id),
                bemerkung     text        CHECK (btrim(bemerkung) <> ''),
                angelegt_am   timestamptz NOT NULL DEFAULT now(),
                UNIQUE (partner_id, jahr)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE bestandsbestaetigung_gegenstand (
                bestandsbestaetigung_id bigint  NOT NULL REFERENCES bestandsbestaetigung (id),
                inventargegenstand_id   bigint  NOT NULL REFERENCES inventargegenstand (id),
                bezeichnung             text    NOT NULL,
                vorhanden               boolean NOT NULL,
                PRIMARY KEY (bestandsbestaetigung_id, inventargegenstand_id)
            )
        SQL);

        // Der Rücklauf ist ein eigenes Dokument; sehen darf ihn, wer auch Leihverträge sieht
        DB::insert(<<<'SQL'
            INSERT INTO dokumentart (schluessel, bezeichnung, bereich, recht_sehen, aufbewahrungsklasse, reihenfolge)
            SELECT 'bestandsbestaetigung', 'Bestandsbestätigung', 'Vorstand', 'beschluesse_sehen', 'geschaeftsbrief', max(reihenfolge) + 1
              FROM dokumentart
        SQL);

        Protokoll::fuehren('bestandsbestaetigung');
        Protokoll::fuehren('bestandsbestaetigung_gegenstand', 'bestandsbestaetigung_id');
        Rechte::anfuegen('bestandsbestaetigung', 'bestandsbestaetigung_gegenstand');
    }

    /**
     * Vorschlag „Inventar aufnehmen“ (10.15): Fundus schlägt für Buchungen der Anschaffungskategorien
     * ab der Wertgrenze die Aufnahme vor. Nicht jede Anschaffung ist Inventar: Was der Schule
     * geschenkt wird, ist Sachförderung (10.15). Damit der Vorschlag verschwindet, wird die
     * Entscheidung mit Grund festgehalten, unveränderlich wie eine Aktennotiz.
     */
    private function keinInventar(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE inventar_kein_gegenstand (
                buchung_id  bigint      PRIMARY KEY REFERENCES buchung (id),
                begruendung text        NOT NULL CHECK (btrim(begruendung) <> ''),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        Protokoll::fuehren('inventar_kein_gegenstand', 'buchung_id');
        Rechte::anfuegen('inventar_kein_gegenstand');
    }

    /**
     * Der Leihvertrag ist ein Dokument am Gegenstand bzw. an mehreren Gegenständen (10.15). Dafür
     * bekommt der Dokumentbezug ein weiteres Ziel, wie in der Dokumente-Migration vorgesehen.
     *
     * Die Regel „genau ein Ziel“ wird aus ihrer bestehenden Fassung erweitert, nicht neu
     * geschrieben: So bleiben Ziele erhalten, die andere Migrationen inzwischen ergänzt haben.
     */
    private function dokumentbezug(): void
    {
        DB::statement('ALTER TABLE dokumentbezug ADD COLUMN inventargegenstand_id bigint REFERENCES inventargegenstand (id)');
        DB::statement('ALTER TABLE dokumentbezug ADD CONSTRAINT dokumentbezug_dokument_id_inventargegenstand_id_key UNIQUE (dokument_id, inventargegenstand_id)');
        DB::statement('CREATE INDEX dokumentbezug_inventargegenstand_id_index ON dokumentbezug (inventargegenstand_id)');

        $bisher = (string) DB::scalar(
            "select pg_get_constraintdef(oid) from pg_constraint where conname = 'dokumentbezug_genau_ein_ziel' and conrelid = 'dokumentbezug'::regclass",
        );
        $neu = preg_replace('/num_nonnulls\((.*?)\)\s*=\s*1/', 'num_nonnulls($1, inventargegenstand_id) = 1', $bisher, 1, $anzahl);
        if ($anzahl !== 1) {
            throw new RuntimeException("Regel dokumentbezug_genau_ein_ziel hat eine unerwartete Form: {$bisher}");
        }
        DB::statement('ALTER TABLE dokumentbezug DROP CONSTRAINT dokumentbezug_genau_ein_ziel');
        DB::statement("ALTER TABLE dokumentbezug ADD CONSTRAINT dokumentbezug_genau_ein_ziel {$neu}");
    }
};

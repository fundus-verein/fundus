<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dokumente, der Kern des DMS (Fachkonzept 5.4.13, 11.7, Bau-Reihenfolge 21.4 Schritt 1).
 *
 *   Aufbewahrungsklasse = wie lange eine Art von Unterlagen aufzubewahren ist (17.4)
 *   Dokumentart         = Klassifizierungskatalog: was ist es, wer darf es sehen, wie lange bleibt es
 *   Dokument            = Klammer: Titel, Eingang, Art, Status
 *   Dokumentversion     = die Datei selbst, unveränderlich (G5); eine neue Fassung ist eine neue Version
 *   Dokumentbezug       = worum geht es (Partner, Mitgliedschaft …), n:m
 *
 * Die Dateien liegen nicht in der Datenbank, sondern im Speicher-Volume (Ablage "dokumente",
 * benannt nach ihrem SHA-256). Die Datenbank hält die Prüfsumme, damit sich jede Datei gegen
 * ihren Eintrag prüfen lässt.
 *
 * Noch nicht hier (eigene Schritte der Bau-Reihenfolge): Teildokumente, Texterkennung und
 * Volltextsuche, Klassifizierungsvorschläge, Vorgänge (11.8), externe Ablage (18.5), Löschliste (17.4).
 * Belege (10.6) bauen auf dieser Tabelle auf und folgen mit dem Kassenbuch.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->recht();
        $this->aufbewahrungsklasse();
        $this->dokumentart();
        $this->dokument();
        $this->version();
        $this->bezug();
    }

    /**
     * Neues Recht „Dokumente ablegen und klassifizieren“ (Matrix 4.3, Zeile „Posteingang bearbeiten,
     * Dokumente klassifizieren“): Vorstand, Kasse, Schriftführung und Mitgliederverwaltung.
     * Sehen darf ein klassifiziertes Dokument, wer das Recht seiner Dokumentart hat.
     */
    private function recht(): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'dokumente_bearbeiten', 'Dokumente ablegen und klassifizieren', 'schreiben', true,
                   'Post & Dokumente', '4.3, 11.7', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'stellv_vorsitz', 'vorstand', 'kasse', 'schriftfuehrung', 'mitgliederverwaltung'] as $rolle) {
            DB::insert(
                "insert into rollenrecht (rolle, recht, gueltig) values (?, 'dokumente_bearbeiten', daterange(null, null))",
                [$rolle],
            );
        }
    }

    /**
     * Aufbewahrungsfristen als Katalog (17.4). Gesetzliche Fristen sind Untergrenzen (I32); die
     * Löschliste, die daraus Vorschläge macht, kommt mit dem Löschkonzept.
     */
    private function aufbewahrungsklasse(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE aufbewahrungsklasse (
                schluessel  text    PRIMARY KEY CHECK (schluessel ~ '^[a-z_]+$'),
                bezeichnung text    NOT NULL UNIQUE,
                frist_monate integer CHECK (frist_monate > 0),   -- leer = dauerhaft
                beginn      text    NOT NULL CHECK (beginn IN ('Ende des Kalenderjahres', 'Eingang')),
                grundlage   text    NOT NULL
            )
        SQL);

        $klassen = [
            ['buchungsbeleg',   'Buchungsbelege',                                96,   'Ende des Kalenderjahres', '§ 147 AO (seit 2025: 8 Jahre)'],
            ['buecher',         'Bücher, Aufzeichnungen, Jahresberichte',       120,  'Ende des Kalenderjahres', '§ 147 AO'],
            ['geschaeftsbrief', 'Geschäftsbriefe',                               72,   'Ende des Kalenderjahres', '§ 147 AO'],
            ['mitgliedsunterlage', 'Mitgliedsunterlagen',                        36,   'Ende des Kalenderjahres', '§ 195 BGB (Verjährung); Beginn genau genommen Ende des Austrittsjahres, das prüft die Löschliste'],
            ['foerderantrag',   'Förderanträge',                                 120,  'Ende des Kalenderjahres', 'Nachweis der Mittelverwendung; abgelehnte 3 Jahre, das prüft die Löschliste'],
            ['vereinsgedaechtnis', 'Protokolle, Beschlüsse, Satzung',            null, 'Ende des Kalenderjahres', 'berechtigtes Interesse; Personenbezüge werden später pseudonymisiert'],
            ['posteingang',     'Nicht zugeordnete Eingänge',                     6,    'Eingang',                 'Fachkonzept 17.4'],
        ];
        foreach ($klassen as [$schluessel, $bezeichnung, $monate, $beginn, $grundlage]) {
            DB::insert(
                'insert into aufbewahrungsklasse (schluessel, bezeichnung, frist_monate, beginn, grundlage) values (?, ?, ?, ?, ?)',
                [$schluessel, $bezeichnung, $monate, $beginn, $grundlage],
            );
        }

        Protokoll::fuehren('aufbewahrungsklasse', 'schluessel');
        Rechte::lesen('aufbewahrungsklasse');
    }

    /**
     * Klassifizierungskatalog mit der Vorgabe aus 11.7. Aus der Art folgt, wer ein Dokument sehen
     * darf (ein Recht der Matrix) und wie lange es aufbewahrt wird. Ein Verein kann Arten
     * ergänzen (5.12); die Oberfläche dafür folgt.
     */
    private function dokumentart(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE dokumentart (
                schluessel            text    PRIMARY KEY CHECK (schluessel ~ '^[a-z_]+$'),
                bezeichnung           text    NOT NULL UNIQUE,
                bereich               text    NOT NULL,
                recht_sehen           text    NOT NULL REFERENCES recht (schluessel),
                aufbewahrungsklasse   text    NOT NULL REFERENCES aufbewahrungsklasse (schluessel),
                -- nicht in die externe Ablage auf dem NAS spiegeln, z. B. Bankunterlagen (18.5)
                extern_ausgeschlossen boolean NOT NULL DEFAULT false,
                aktiv                 boolean NOT NULL DEFAULT true,
                reihenfolge           integer NOT NULL UNIQUE
            )
        SQL);

        //   schlüssel                   bezeichnung                    bereich        sehen                       aufbewahrung          extern aus
        $arten = [
            ['beitrittserklaerung',      'Beitrittserklärung',          'Mitglieder',  'mitglieder_sehen',         'mitgliedsunterlage', false],
            ['kuendigung',               'Kündigung',                   'Mitglieder',  'mitglieder_sehen',         'mitgliedsunterlage', false],
            ['stammdatenaenderung',      'Stammdatenänderung',          'Mitglieder',  'mitglieder_sehen',         'mitgliedsunterlage', false],
            ['sepa_mandat',              'SEPA-Mandat',                 'Mitglieder',  'bankdaten_sehen',          'buchungsbeleg',      true],
            ['foerderantrag',            'Förderantrag',                'Anträge',     'antraege_sehen',           'foerderantrag',      false],
            ['verwendungsnachweis',      'Verwendungsnachweis',         'Anträge',     'antraege_sehen',           'foerderantrag',      false],
            ['rechnung',                 'Rechnung',                    'Finanzen',    'kassenbuch_einzeln_sehen', 'buchungsbeleg',      false],
            ['e_rechnung',               'E-Rechnung',                  'Finanzen',    'kassenbuch_einzeln_sehen', 'buchungsbeleg',      false],
            ['quittung',                 'Quittung',                    'Finanzen',    'kassenbuch_einzeln_sehen', 'buchungsbeleg',      false],
            ['kontoauszug',              'Kontoauszug',                 'Finanzen',    'kassenbuch_einzeln_sehen', 'buchungsbeleg',      true],
            ['bankmitteilung',           'Bankmitteilung',              'Finanzen',    'kassenbuch_einzeln_sehen', 'buchungsbeleg',      true],
            ['bescheid',                 'Bescheid',                    'Finanzen',    'finanzen_summen_sehen',    'buecher',            false],
            ['vertrag',                  'Vertrag',                     'Vorstand',    'beschluesse_sehen',        'geschaeftsbrief',    false],
            ['leihvertrag',              'Leihvertrag',                 'Vorstand',    'beschluesse_sehen',        'geschaeftsbrief',    false],
            ['protokoll',                'Protokoll',                   'Vorstand',    'beschluesse_sehen',        'vereinsgedaechtnis', false],
            ['schriftverkehr',           'Allgemeiner Schriftverkehr',  'Allgemein',   'dokumente_bearbeiten',     'geschaeftsbrief',    false],
            ['sonstiges',                'Sonstiges',                   'Allgemein',   'dokumente_bearbeiten',     'posteingang',        false],
        ];
        foreach ($arten as $i => [$schluessel, $bezeichnung, $bereich, $sehen, $aufbewahrung, $extern]) {
            DB::insert(
                'insert into dokumentart (schluessel, bezeichnung, bereich, recht_sehen, aufbewahrungsklasse, extern_ausgeschlossen, reihenfolge) values (?, ?, ?, ?, ?, ?, ?)',
                [$schluessel, $bezeichnung, $bereich, $sehen, $aufbewahrung, $extern, $i + 1],
            );
        }

        Protokoll::fuehren('dokumentart', 'schluessel');
        Rechte::lesen('dokumentart');
    }

    /**
     * Status (11.7): neu → klassifiziert → in Bearbeitung → erledigt. Ein neues Dokument hat noch
     * keine Art; jedes andere hat eine. Gelöscht wird ein Dokument nur über die Löschliste (17.4),
     * darum darf die Anwendung hier nichts löschen.
     */
    private function dokument(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE dokument (
                id            bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                titel         text        NOT NULL CHECK (btrim(titel) <> ''),
                dokumentart   text        REFERENCES dokumentart (schluessel),
                eingangsweg   text        NOT NULL CHECK (eingangsweg IN ('Upload', 'Scan', 'E-Mail', 'Portal', 'System')),
                -- maßgeblich für Fristen (I37): bei Papier der Tag des Eingangs, nicht des Scannens
                eingangsdatum date        NOT NULL,
                status        text        NOT NULL DEFAULT 'neu'
                                          CHECK (status IN ('neu', 'klassifiziert', 'in Bearbeitung', 'erledigt')),
                angelegt_am   timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT dokument_art_passt_zum_status CHECK ((dokumentart IS NULL) = (status = 'neu'))
            )
        SQL);

        // Die Liste sucht nach Art (Sichtbarkeit) und Eingang (docs/technik/datenmodell.md › Indizes)
        DB::statement('CREATE INDEX dokument_dokumentart_index ON dokument (dokumentart)');

        Protokoll::fuehren('dokument');
        Rechte::anfuegen('dokument');
        DB::statement('GRANT UPDATE (titel, dokumentart, eingangsdatum, status) ON dokument TO '.Rechte::ANWENDUNG);
    }

    /**
     * Versionen sind unveränderlich (G5, 10.6: „ein falsch gescannter Beleg wird durch eine neue
     * Version ersetzt, die alte bleibt nachvollziehbar“). Einzige Ausnahme ist die Sichtkontrolle
     * beim ersetzenden Scannen (11.7): Sie wird einmal vermerkt (wer, wann) und dann nie wieder geändert.
     */
    private function version(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE dokumentversion (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                dokument_id        bigint      NOT NULL REFERENCES dokument (id),
                nummer             integer     NOT NULL CHECK (nummer > 0),
                dateiname          text        NOT NULL CHECK (btrim(dateiname) <> ''),
                mime               text        NOT NULL,
                groesse            bigint      NOT NULL CHECK (groesse > 0),
                sha256             text        NOT NULL CHECK (sha256 ~ '^[0-9a-f]{64}$'),
                -- warum eine neue Version (z. B. „Rückseite fehlte“); bei der ersten leer
                grund              text,
                hochgeladen_von    bigint      REFERENCES users (id),
                hochgeladen_am     timestamptz NOT NULL DEFAULT now(),
                sichtkontrolle_von bigint      REFERENCES users (id),
                sichtkontrolle_am  timestamptz,
                UNIQUE (dokument_id, nummer),
                CONSTRAINT dokumentversion_grund CHECK ((nummer = 1) = (grund IS NULL)),
                CONSTRAINT dokumentversion_sichtkontrolle CHECK ((sichtkontrolle_von IS NULL) = (sichtkontrolle_am IS NULL))
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION dokumentversion_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Dokumentversionen werden nicht gelöscht; eine neue Fassung ist eine neue Version (G5).'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF TG_OP = 'INSERT' THEN
                    -- lückenlos hochzählen, damit "Version 3" immer zwei Vorgänger hat
                    IF NEW.nummer <> coalesce((SELECT max(nummer) FROM dokumentversion WHERE dokument_id = NEW.dokument_id), 0) + 1 THEN
                        RAISE EXCEPTION 'Die nächste Version von Dokument % hat eine andere Nummer.', NEW.dokument_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.sichtkontrolle_von IS NOT NULL THEN
                        RAISE EXCEPTION 'Die Sichtkontrolle kommt nach dem Hochladen.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                -- UPDATE: nur die Sichtkontrolle, nur einmal
                IF (NEW.id, NEW.dokument_id, NEW.nummer, NEW.dateiname, NEW.mime, NEW.groesse, NEW.sha256,
                    NEW.grund, NEW.hochgeladen_von, NEW.hochgeladen_am)
                   IS DISTINCT FROM
                   (OLD.id, OLD.dokument_id, OLD.nummer, OLD.dateiname, OLD.mime, OLD.groesse, OLD.sha256,
                    OLD.grund, OLD.hochgeladen_von, OLD.hochgeladen_am) THEN
                    RAISE EXCEPTION 'Eine Dokumentversion ist unveränderlich (G5).'
                        USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.sichtkontrolle_von IS NOT NULL THEN
                    RAISE EXCEPTION 'Die Sichtkontrolle ist schon vermerkt.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER dokumentversion_schuetzen
                BEFORE INSERT OR UPDATE OR DELETE ON dokumentversion
                FOR EACH ROW EXECUTE FUNCTION dokumentversion_schuetzen();
        SQL);

        Protokoll::fuehren('dokumentversion');
        Rechte::anfuegen('dokumentversion');
        DB::statement('GRANT UPDATE (sichtkontrolle_von, sichtkontrolle_am) ON dokumentversion TO '.Rechte::ANWENDUNG);
    }

    /**
     * Bezüge (5.4.13): Ein Dokument kann mehrere Objekte betreffen, z. B. die Kündigung zweier
     * Familienmitglieder. Je Bezug genau ein Ziel mit echtem Fremdschlüssel, damit die Datenbank
     * prüft, dass es das Objekt gibt. Weitere Ziele (Antrag, Beschluss, Projekt, Inventar) kommen
     * als Spalte dazu, wenn es die Tabellen gibt; Belege hängen über eine eigene Tabelle an Buchungen.
     */
    private function bezug(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE dokumentbezug (
                id                bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                dokument_id       bigint      NOT NULL REFERENCES dokument (id),
                rolle             text        NOT NULL CHECK (rolle IN ('betrifft', 'Anlage zu', 'Nachweis für')),
                partner_id        bigint      REFERENCES partner (id),
                mitgliedschaft_id bigint      REFERENCES mitgliedschaft (id),
                angelegt_am       timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT dokumentbezug_genau_ein_ziel CHECK (num_nonnulls(partner_id, mitgliedschaft_id) = 1),
                UNIQUE (dokument_id, partner_id),
                UNIQUE (dokument_id, mitgliedschaft_id)
            )
        SQL);

        // „Am Objekt sichtbar“ (11.7): Die Partneransicht sucht die Dokumente eines Partners
        DB::statement('CREATE INDEX dokumentbezug_partner_id_index ON dokumentbezug (partner_id)');
        DB::statement('CREATE INDEX dokumentbezug_mitgliedschaft_id_index ON dokumentbezug (mitgliedschaft_id)');

        Protokoll::fuehren('dokumentbezug');
        // Ein falscher Bezug wird gelöst (Zeile löschen, mit Begründung im Protokoll), nicht geändert
        Rechte::verknuepfen('dokumentbezug');
    }
};

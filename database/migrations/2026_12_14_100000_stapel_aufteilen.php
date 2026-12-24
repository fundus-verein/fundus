<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Scan-Stapel aufteilen (Fachkonzept 11.6, 11.7 „Mehrteilige Dokumente“, 11.9 Stufe 1).
 *
 * Mitgliedsanträge kommen oft als Stapel: eine PDF mit vielen Seiten, in der mehrere Schriftstücke
 * hintereinanderliegen. Das System erkennt auf jeder Seite einen QR-Code (eigene Formulare tragen
 * ihn, 11.9) und schlägt vor, wo ein neues Dokument beginnt. Ein Mensch prüft, korrigiert seitenweise
 * und übernimmt. Erst dann entstehen die Teildokumente (I35: ein Vorschlag ändert nie selbst Fachdaten).
 *
 *   dokumentart.qr_kennung  Welche Art im QR-Code steht (z. B. EINTRITT). Daten, kein Code (5.12).
 *   stapelanalyse           Eine Analyse je Stapel-Version: wie viele Seiten, wann, von wem, ob übernommen.
 *   stapelseite             Je Seite: was gelesen wurde, was das System vorschlug (bleibt für die
 *                           Trefferquote erhalten, 11.9) und was jetzt gilt (nach Korrektur durch den Menschen).
 *   dokumentteil            Ein Teildokument verweist auf seinen Stapel und die Seiten daraus. Das Teil ist
 *                           ein ganz normales Dokument mit eigener Datei; der Stapel bleibt unverändert.
 *
 * Löschen: Alle drei Tabellen hängen mit ON DELETE CASCADE an ihrem Dokument bzw. ihrer Version. Löscht
 * die Löschliste (17.4) einen Stapel, gehen seine Analyse und die Verweise der Teile mit; die Teile
 * selbst bleiben, denn ihre Dateien sind eigenständige Auszüge mit eigener Aufbewahrungsfrist.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->kennung();
        $this->analyse();
        $this->seiten();
        $this->teile();
    }

    /**
     * Kennung der Dokumentart im QR-Code (Format „FV1|ART|BEZUG|FORMULAR|SEITE/GESAMT“, technische
     * Konzeption 3.2). Vorgabe für die Arten, die Fundus selbst als Formular druckt. „TRENNER“ ist
     * keine Art, sondern das Trennblatt, darum steht es nicht hier.
     */
    private function kennung(): void
    {
        DB::statement('ALTER TABLE dokumentart ADD COLUMN qr_kennung text');
        DB::statement("ALTER TABLE dokumentart ADD CONSTRAINT dokumentart_qr_kennung CHECK (qr_kennung ~ '^[A-Z][A-Z0-9_]{1,19}$' AND qr_kennung <> 'TRENNER')");
        DB::statement('ALTER TABLE dokumentart ADD CONSTRAINT dokumentart_qr_kennung_eindeutig UNIQUE (qr_kennung)');

        foreach ([
            'beitrittserklaerung' => 'EINTRITT',
            'kuendigung' => 'KUENDIGUNG',
            'stammdatenaenderung' => 'STAMMDATEN',
            'sepa_mandat' => 'MANDAT',
            'foerderantrag' => 'FOERDERANTRAG',
        ] as $art => $kennung) {
            DB::update('UPDATE dokumentart SET qr_kennung = ? WHERE schluessel = ?', [$kennung, $art]);
        }
    }

    private function analyse(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE stapelanalyse (
                dokumentversion_id bigint      PRIMARY KEY REFERENCES dokumentversion (id) ON DELETE CASCADE,
                seitenzahl         integer     NOT NULL CHECK (seitenzahl > 0),
                -- womit erkannt wurde (heute nur 'QR'; die Texterkennung kommt als weiteres Verfahren)
                verfahren          text        NOT NULL CHECK (btrim(verfahren) <> ''),
                analysiert_am      timestamptz NOT NULL DEFAULT now(),
                analysiert_von     bigint      REFERENCES users (id),
                uebernommen_am     timestamptz,
                uebernommen_von    bigint      REFERENCES users (id),
                CONSTRAINT stapelanalyse_uebernommen CHECK ((uebernommen_am IS NULL) = (uebernommen_von IS NULL))
            )
        SQL);

        Protokoll::fuehren('stapelanalyse', 'dokumentversion_id');
        Rechte::anfuegen('stapelanalyse');
        // Einzige Änderung: das Übernehmen (danach ist der Stapel erledigt)
        DB::statement('GRANT UPDATE (uebernommen_am, uebernommen_von) ON stapelanalyse TO '.Rechte::ANWENDUNG);
    }

    /**
     * Was auf einer Seite gelesen wurde und wie sie behandelt wird.
     *
     * Rolle:  Anfang (Seite 1 eines Formulars), Folge (weitere Seite), Trenner (Trennblatt),
     *         Leer (praktisch weiß), Ohne Kennung (kein Code lesbar).
     * Gilt:   beginnt_dokument und ausgeschlossen. Ein ausgeschlossenes Blatt mit beginnt_dokument trennt
     *         trotzdem (so wirkt das Trennblatt). Die Spalten *_vorschlag halten fest, was das System
     *         vorgeschlagen hat; nur die Spalten ohne Zusatz ändert der Mensch.
     */
    private function seiten(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE stapelseite (
                dokumentversion_id       bigint  NOT NULL REFERENCES stapelanalyse (dokumentversion_id) ON DELETE CASCADE,
                seite                    integer NOT NULL CHECK (seite > 0),
                -- Inhalt des QR-Codes, wie gelesen; leer, wenn keiner lesbar war
                kennung                  text,
                rolle                    text    NOT NULL CHECK (rolle IN ('Anfang', 'Folge', 'Trenner', 'Leer', 'Ohne Kennung')),
                -- aus der Kennung abgeleitet; bleibt leer, wenn der Verein die Kennung keiner Art zugeordnet hat
                dokumentart              text    REFERENCES dokumentart (schluessel),
                beginnt_dokument         boolean NOT NULL,
                ausgeschlossen           boolean NOT NULL,
                beginnt_dokument_vorschlag boolean NOT NULL,
                ausgeschlossen_vorschlag boolean NOT NULL,
                PRIMARY KEY (dokumentversion_id, seite)
            )
        SQL);

        Protokoll::fuehren('stapelseite', 'dokumentversion_id');
        Rechte::anfuegen('stapelseite');
        DB::statement('GRANT UPDATE (beginnt_dokument, ausgeschlossen) ON stapelseite TO '.Rechte::ANWENDUNG);
    }

    /**
     * Teildokument → Stapel. Das Teil ist ein Dokument wie jedes andere (eigene Version, eigene Datei,
     * eigene Art und Aufbewahrung); diese Tabelle hält nur fest, woher es stammt (11.7: „die Teile
     * verweisen darauf“). Die Seiten stehen als Liste, weil leere Rückseiten mittendrin fehlen können.
     */
    private function teile(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE dokumentteil (
                dokument_id       bigint    PRIMARY KEY REFERENCES dokument (id) ON DELETE CASCADE,
                quelle_version_id bigint    NOT NULL REFERENCES dokumentversion (id) ON DELETE CASCADE,
                seiten            integer[] NOT NULL CHECK (cardinality(seiten) > 0 AND array_position(seiten, NULL) IS NULL)
            )
        SQL);

        Protokoll::fuehren('dokumentteil', 'dokument_id');
        Rechte::anfuegen('dokumentteil');
    }
};

<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Texterkennung für Scan-Stapel (Fachkonzept 11.8, 11.9 Stufe 2).
 *
 * Anträge, die nicht auf einem eigenen Formular mit QR-Code stehen (Vordrucke anderer Stellen, alte
 * Formulare), erkennt Fundus am Text: Die Seite wird gelesen (Tesseract, lokal, ohne externen Dienst)
 * und mit den Erkennungsregeln verglichen. Ein Treffer ist wie ein QR-Code nur ein Vorschlag (I35).
 *
 *   erkennungsregel                 Stichwort → Dokumentart. Daten, kein Code (5.12): der Verein pflegt
 *                                   die Wörter, an denen er seine Vordrucke erkennt. Die Regeln gelten
 *                                   für jede Art, also später auch für die Rechnungserkennung (10.6.1).
 *   stapelseite.erkannt_stichwort   Welches Stichwort die Seite erkannt hat. Der gelesene Text selbst wird
 *                                   nicht gespeichert (Datenminimierung): er kann Namen, Anschriften und
 *                                   Bankdaten enthalten.
 *   aufbewahrungsklasse scanstapel  Der Original-Stapel wird nach 3 Monaten gelöscht. Die Teildokumente
 *                                   sind eigene Dokumente und behalten die Frist ihrer Art (11.7).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->stapelart();
        $this->regeln();

        DB::statement('ALTER TABLE stapelseite ADD COLUMN erkannt_stichwort text CHECK (erkannt_stichwort IS NULL OR btrim(erkannt_stichwort) <> \'\')');
    }

    private function stapelart(): void
    {
        DB::insert(
            'insert into aufbewahrungsklasse (schluessel, bezeichnung, frist_monate, beginn, grundlage) values (?, ?, ?, ?, ?)',
            ['scanstapel', 'Original-Scan-Stapel', 3, 'Eingang', 'Fachkonzept 11.7: Die Teildokumente behalten ihre eigene Frist; der Stapel ist nur das Eingangsmedium'],
        );

        DB::insert(
            'insert into dokumentart (schluessel, bezeichnung, bereich, recht_sehen, aufbewahrungsklasse, extern_ausgeschlossen, reihenfolge)
             values (?, ?, ?, ?, ?, ?, (select coalesce(max(reihenfolge), 0) + 1 from dokumentart))',
            ['scanstapel', 'Scan-Stapel', 'Allgemein', 'dokumente_bearbeiten', 'scanstapel', false],
        );
    }

    /**
     * Vorgabe für die Arten, die ein Verein am Titel eines Vordrucks erkennt. Die Wörter sind übliche
     * Überschriften; jeder Verein ergänzt seine eigenen. Die Anwendung darf die Regeln ändern (protokolliert); die Pflegemaske folgt.
     */
    private function regeln(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE erkennungsregel (
                id          bigint  GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                dokumentart text    NOT NULL REFERENCES dokumentart (schluessel),
                -- ein Wort oder eine Wendung, wie sie auf dem Vordruck steht; Groß-/Kleinschreibung,
                -- Leerzeichen und Satzzeichen spielen beim Vergleich keine Rolle
                stichwort   text    NOT NULL CHECK (length(regexp_replace(stichwort, '[^[:alnum:]]', '', 'g')) >= 4),
                aktiv       boolean NOT NULL DEFAULT true,
                UNIQUE (dokumentart, stichwort)
            )
        SQL);

        foreach ([
            'beitrittserklaerung' => ['Beitrittserklärung', 'Aufnahmeantrag', 'Mitgliedsantrag', 'Antrag auf Mitgliedschaft'],
            'kuendigung' => ['Kündigung der Mitgliedschaft', 'Austrittserklärung'],
            'stammdatenaenderung' => ['Änderung der Stammdaten', 'Adressänderung'],
            'sepa_mandat' => ['SEPA-Lastschriftmandat', 'Lastschriftmandat'],
        ] as $art => $woerter) {
            foreach ($woerter as $wort) {
                DB::insert('insert into erkennungsregel (dokumentart, stichwort) values (?, ?)', [$art, $wort]);
            }
        }

        Protokoll::fuehren('erkennungsregel');
        Rechte::schreiben('erkennungsregel');
    }
};

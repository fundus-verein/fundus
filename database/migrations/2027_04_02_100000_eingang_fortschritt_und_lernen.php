<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eingang schneller und ehrlicher lesen, Klassen lernen (Fachkonzept 11.7, 11.9; 26.11.2026).
 *
 *   ki_auftrag.fortschritt_*      echter Fortschritt eines Laufs statt geschätztem Balken: wie viele Schritte von wie
 *                                 vielen fertig sind und welcher Schritt läuft („Texterkennung“, „Bildmodell“ …).
 *   ki_auftrag.lebenszeichen_am   wann der Lauf zuletzt etwas gemeldet hat. Abgebrochen ist erst, wer lange schweigt,
 *                                 nicht wer lange läuft (vorher stand ein großer Stapel nach 16 Minuten auf „Fehler“).
 *   stapelanalyse_seite.gelernt_* Vorschlag der lernenden Erkennung je Seite: Klasse mit Sicherheit (0–100) und ob hier ein
 *                                 Schriftstück beginnt.
 *   stapelanalyse_merkmal         gehashte Wortzähler je gelesener Seite, das Lernmaterial (26.11.2026, Entscheidung
 *                                 „Nur Wortmerkmale (gehasht)“). Kein lesbarer Text: Wörter werden mit einem Schlüssel
 *                                 gehasht und auf 2^18 Fächer verteilt, viele Wörter teilen sich ein Fach.
 *
 * stapelanalyse_merkmal ohne Änderungsprotokoll: eine Ableitung der Maschine wie `ki_lesung`, sie ändert keine Fachdaten
 * und enthält nichts, was ein Mensch je eingegeben hat; das Protokoll wüchse nur mit Zahlenreihen. Gelöscht wird mit der
 * Dokumentversion.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE ki_auftrag
                ADD COLUMN fortschritt_fertig integer CHECK (fortschritt_fertig >= 0),
                ADD COLUMN fortschritt_gesamt integer CHECK (fortschritt_gesamt >= 1),
                ADD COLUMN fortschritt_schritt text CHECK (btrim(fortschritt_schritt) <> ''),
                ADD COLUMN lebenszeichen_am timestamptz,
                ADD CONSTRAINT ki_auftrag_fortschritt CHECK (fortschritt_fertig IS NULL OR fortschritt_fertig <= fortschritt_gesamt);

            ALTER TABLE stapelanalyse_seite
                ADD COLUMN gelernt_dokumentklasse text REFERENCES dokumentklasse (schluessel),
                ADD COLUMN gelernt_sicherheit     smallint CHECK (gelernt_sicherheit BETWEEN 0 AND 100),
                ADD COLUMN gelernt_beginnt        boolean,
                ADD CONSTRAINT stapelanalyse_seite_gelernt CHECK ((gelernt_dokumentklasse IS NULL) = (gelernt_sicherheit IS NULL));

            CREATE TABLE stapelanalyse_merkmal (
                dokument_version_id bigint  NOT NULL,
                seite               integer NOT NULL,
                -- Fach (0 bis 262143) => Anzahl, z. B. {"1033": 2, "88412": 1}
                merkmale            jsonb   NOT NULL CHECK (jsonb_typeof(merkmale) = 'object'),
                -- Kennung des Hash-Schlüssels: Merkmale mit einem anderen Schlüssel (neuer APP_KEY) passen nicht zusammen
                schluessel          text    NOT NULL CHECK (btrim(schluessel) <> ''),
                PRIMARY KEY (dokument_version_id, seite),
                FOREIGN KEY (dokument_version_id, seite) REFERENCES stapelanalyse_seite (dokument_version_id, seite) ON DELETE CASCADE
            );
            COMMENT ON TABLE stapelanalyse_merkmal IS 'Post & Dokumente: gehashte Wortzähler je gelesener Seite, Lernmaterial der lernenden Erkennung, kein lesbarer Text';
        SQL);

        // Der Lauf meldet seinen Fortschritt; der Rest des Auftrags bleibt, wie er war
        DB::statement('GRANT UPDATE (fortschritt_fertig, fortschritt_gesamt, fortschritt_schritt, lebenszeichen_am) ON ki_auftrag TO '.Rechte::ANWENDUNG);
        // Lesen, anfügen, löschen; nie umschreiben
        Rechte::verknuepfen('stapelanalyse_merkmal');
    }
};

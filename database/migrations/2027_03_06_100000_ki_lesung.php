<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Was die KI im Eingang je Schriftstück gelesen hat (Fachkonzept 11.7, 11.9; E-43; 23.11.2026).
 *
 * Ein Aufruf an das Bildmodell liefert für einen ganzen Eingang die Schriftstücke mit Seiten, Klasse, Titel und
 * Feldern. Die Teilung und die Klasse landen wie bisher in `stapelseite` (ki_beginnt, ki_dokumentklasse); die Felder
 * stehen hier, je Schriftstück eine Zeile (Seitenbereich im Eingang). Beleg- und Aufnahmevorschlag nehmen sie von hier,
 * ohne Mistral ein zweites Mal zu fragen, auch nachdem ein Teil als eigenes Dokument abgelegt ist (dokumentteil verweist
 * auf Eingang und Seiten).
 *
 * Unverschlüsselt (E-43, 23.11.2026). Kein Änderungsprotokoll: ein Zwischenstand der Maschine wie `ki_auftrag`, er ändert keine Fachdaten;
 * was übernommen wird, steht im Beleg bzw. in der Mitgliedschaft und ist dort protokolliert. Gelöscht wird mit der
 * Dokumentversion und nach 90 Tagen (Zeitplan, Datenminimierung).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE ki_lesung (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                dokumentversion_id bigint      NOT NULL REFERENCES dokumentversion (id) ON DELETE CASCADE,
                erste_seite        integer     NOT NULL CHECK (erste_seite >= 1),
                letzte_seite       integer     NOT NULL,
                -- Schlüssel der Dokumentklasse, die das Modell vorschlägt; kein Fremdschlüssel, eine Klasse darf später wegfallen
                dokumentklasse     text,
                titel              text,
                -- die Antwort je Schriftstück: { "beleg": {...}, "aufnahme": {...} }, Felder als { "wert", "sicherheit" }
                antwort            jsonb       NOT NULL,
                verfahren          text        NOT NULL CHECK (btrim(verfahren) <> ''),
                gelesen_am         timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT ki_lesung_seiten CHECK (letzte_seite >= erste_seite),
                CONSTRAINT ki_lesung_eindeutig UNIQUE (dokumentversion_id, erste_seite)
            )
        SQL);

        // Lesen, anfügen, löschen (neu lesen ersetzt, Aufräumen nach 90 Tagen); nie umschreiben
        Rechte::verknuepfen('ki_lesung');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE ki_lesung');
    }
};

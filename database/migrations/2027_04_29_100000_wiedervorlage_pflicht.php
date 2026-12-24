<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Pflichtenkalender (Fachkonzept 12.2; 3.12.2026).
 *
 * Fundus bringt einen Katalog mit Abgabe-, Melde- und Zahlungspflichten eines Vereins mit (GEMA,
 * Künstlersozialkasse, Steuererklärung …, resources/katalog/pflichten.json). Was für den Verein gilt, übernimmt er
 * als ganz normale Wiedervorlage. Kein eigenes Modell (E-44, ein Muster je Sache): Die Wiedervorlage merkt sich nur,
 * aus welcher Pflicht sie stammt, damit die Seite „Pflichtenkalender“ zeigen kann, was übernommen ist.
 *
 * - pflicht: Schlüssel aus dem Katalog. Kein Fremdschlüssel, der Katalog ist eine Datei der Plattform (wie die
 *   Mustertexte); der Dienst prüft den Schlüssel beim Übernehmen. Beim Erledigen wandert er auf die nächste
 *   Wiederholung mit.
 * - Je Pflicht höchstens eine offene Wiedervorlage (Teilindex), sonst erinnert Fundus doppelt.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE wiedervorlage ADD COLUMN pflicht text CHECK (pflicht ~ '^[a-z][a-z0-9_]*$');
            COMMENT ON COLUMN wiedervorlage.pflicht IS 'Schlüssel der Pflicht aus dem Pflichtenkalender (resources/katalog/pflichten.json), sonst leer';
            CREATE UNIQUE INDEX wiedervorlage_pflicht_offen ON wiedervorlage (pflicht) WHERE status = 'offen' AND pflicht IS NOT NULL;
        SQL);
    }
};

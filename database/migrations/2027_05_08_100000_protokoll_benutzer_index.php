<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Index für „Zuletzt bearbeitet“ auf der Startseite (Audit 22.12.2026, P5; Messung in docs/technik/datenmodell.md ›
 * Indizes): Die Kachel sucht die letzten 300 Einträge eines Kontos (App\Protokoll\ZuletztBearbeitet). Ohne Index las
 * sie bei jedem Öffnen der Startseite das ganze Änderungsprotokoll, das nie kleiner wird.
 *
 * Keine neue Tabelle, darum keine Änderung an Rechten (E-23). Der Index ändert keinen Protokolleintrag (E-05).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX aenderungsprotokoll_benutzer ON aenderungsprotokoll (benutzer_id, lfd_nr)');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Exportprotokoll (Fachkonzept 10.14, 16): neue Berichtsart „system“, damit auch die Systemstatistik (Berichte › System)
 * die Knöpfe PDF/XLSX/ODS aller Berichte hat (Vereinheitlichen V15 B2, 6.12.2026). Nur die Liste der erlaubten
 * Arten wird länger; vorhandene Einträge bleiben unverändert.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE bericht_export DROP CONSTRAINT bericht_export_art_check');
        DB::statement("ALTER TABLE bericht_export ADD CONSTRAINT bericht_export_art_check
            CHECK (art IN ('statistik', 'steuer', 'kassenpruefung', 'jahresbericht', 'vermoegen', 'system'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE bericht_export DROP CONSTRAINT bericht_export_art_check');
        DB::statement("ALTER TABLE bericht_export ADD CONSTRAINT bericht_export_art_check
            CHECK (art IN ('statistik', 'steuer', 'kassenpruefung', 'jahresbericht', 'vermoegen'))");
    }
};

<?php

declare(strict_types=1);

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Welche Mitgliedsarten der öffentliche Mitgliedsantrag anbietet (Fachkonzept 6.1, 15.1; Audit 22.12.2026, N5).
 *
 * Bisher stand jede Art zur Wahl, die für Personen gilt, auch „Ehrenmitglied“, und als erste war sie sogar vorgewählt.
 * Ehrenmitglied wird man aber durch Beschluss, nicht durch Antrag. Die Spalte gehört wie die übrigen Merkmale zum
 * Zustand mit „gilt ab“.
 *
 * Bestand: Arten, die „Ehrenmitglied“ im Namen tragen, sind nicht mehr wählbar, alle anderen bleiben es.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE mitgliedsart_zustand ADD COLUMN im_antrag_waehlbar boolean NOT NULL DEFAULT true');
        DB::statement("COMMENT ON COLUMN mitgliedsart_zustand.im_antrag_waehlbar IS 'Steht im öffentlichen Mitgliedsantrag zur Wahl'");

        DB::transaction(function (): void {
            $ehren = DB::table('mitgliedsart_zustand')->where('bezeichnung', 'ilike', '%ehrenmitglied%');
            if ((clone $ehren)->doesntExist()) {
                return;
            }
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Ehrenmitglied nicht mehr im öffentlichen Mitgliedsantrag anbieten');
            $ehren->update(['im_antrag_waehlbar' => false]);
        });
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE mitgliedsart_zustand DROP COLUMN im_antrag_waehlbar');
    }
};

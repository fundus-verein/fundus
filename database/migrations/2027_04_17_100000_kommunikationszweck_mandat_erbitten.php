<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zweck „Bitte um ein neues SEPA-Mandat“ (Abkürzung A10, 28.11.2026; Fachkonzept 8.2, 11.3): Ist das Mandat
 * verfallen (36 Monate ohne Lastschrift) oder gesperrt, schreibt die Kasse dem Zahler aus der Partneransicht oder der
 * Liste Vereinbarungen & Mandate. Pflichtkommunikation aus der Mitgliedschaft wie die übrigen Mandatsnachrichten,
 * darum ohne Einwilligung, E-Mail oder Brief. Gruppe „beitrag“ nach dem Widerruf (Ordnungsmerkmal, 2027_03_30).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(
            'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal, gruppe, reihenfolge)
             values (?, ?, ?, ?, ?, ?::text[], ?, ?, ?)',
            ['mandat_erbitten', 'Bitte um ein neues SEPA-Mandat', true, 'nie', null, '{email,brief}', 'email', 'beitrag', 65],
        );
    }

    public function down(): void
    {
        DB::delete("delete from kommunikationszweck where schluessel = 'mandat_erbitten'");
    }
};

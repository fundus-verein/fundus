<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use Illuminate\Support\Facades\DB;

/**
 * Die Summenregeln des Kassenbuchs (I15, I48) prüft die Datenbank erst beim COMMIT, weil eine
 * Buchung in mehreren Schritten entsteht. Ein Dienst ruft jetztPruefen() am Ende seiner
 * Transaktion auf: Dann kommt ein Verstoß sofort und gehört zu genau diesem Vorgang, auch wenn
 * der Dienst Teil einer größeren Transaktion ist (z. B. Nacherfassung, Tests).
 *
 * SET CONSTRAINTS … IMMEDIATE führt alle ausstehenden Prüfungen sofort aus; danach wird wieder
 * auf "aufgeschoben" gestellt, damit der nächste Vorgang wieder in Schritten arbeiten kann.
 */
final class Kassenbuchregeln
{
    private const PRUEFUNGEN = 'buchung_summen_pruefen, barkasse_nie_negativ';

    public static function jetztPruefen(): void
    {
        DB::statement('SET CONSTRAINTS '.self::PRUEFUNGEN.' IMMEDIATE');
        DB::statement('SET CONSTRAINTS '.self::PRUEFUNGEN.' DEFERRED');
    }
}

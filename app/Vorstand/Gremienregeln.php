<?php

declare(strict_types=1);

namespace App\Vorstand;

use Illuminate\Support\Facades\DB;

/**
 * Die zeitlichen Regeln zwischen Gremium, Amt und Besetzung (I7) prüft die Datenbank erst beim
 * COMMIT, weil Zeitreihen in Schritten geschrieben werden (Migration 2026_11_22_100000). Ein Dienst
 * ruft jetztPruefen() am Ende seiner Transaktion auf, damit ein Verstoß sofort und zu genau diesem
 * Vorgang kommt, auch innerhalb einer größeren Transaktion (wie Kassenbuchregeln).
 */
final class Gremienregeln
{
    public static function jetztPruefen(): void
    {
        DB::statement('SET CONSTRAINTS gremienregeln IMMEDIATE');
        DB::statement('SET CONSTRAINTS gremienregeln DEFERRED');
    }
}

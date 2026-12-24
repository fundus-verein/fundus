<?php

declare(strict_types=1);

namespace App\Betrieb;

use Illuminate\Support\Facades\DB;

/**
 * Räumt abgelaufene Einträge des Datenbank-Zwischenspeichers auf (Audit 20.11.2026, B-08, DSGVO Art. 5).
 *
 * Laravel löscht einen abgelaufenen Eintrag erst, wenn jemand denselben Schlüssel wieder liest. Schlüssel, die nie
 * wieder gefragt werden, bleiben sonst für immer liegen. Darunter sind die Zähler der Anmelde- und Formulardrosseln,
 * deren Schlüssel IP-Adressen oder Prüfsummen von E-Mail-Adressen enthalten. Für Sperren (`cache_locks`) gilt dasselbe.
 * Läuft täglich aus dem Zeitplan (routes/console.php); bei einem anderen CACHE_STORE gibt es nichts zu tun.
 */
final class Zwischenspeicher
{
    /** @return int Anzahl der gelöschten Einträge */
    public function abgelaufeneLoeschen(): int
    {
        if (config('cache.default') !== 'database') {
            return 0;
        }
        $name = config('cache.stores.database.connection');
        $verbindung = DB::connection(is_string($name) ? $name : null);
        $jetzt = now()->getTimestamp();
        $tabelle = config()->string('cache.stores.database.table', 'cache');
        $sperren = config('cache.stores.database.lock_table');
        $sperren = is_string($sperren) && $sperren !== '' ? $sperren : 'cache_locks';

        return $verbindung->table($tabelle)->where('expiration', '<=', $jetzt)->delete()
            + $verbindung->table($sperren)->where('expiration', '<=', $jetzt)->delete();
    }
}

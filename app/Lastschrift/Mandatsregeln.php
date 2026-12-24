<?php

declare(strict_types=1);

namespace App\Lastschrift;

use Illuminate\Support\Facades\DB;

/**
 * Die Regeln zwischen Mandat und Bankverbindung (I5, Kontoinhaber = Zahlungspflichtiger) prüft
 * die Datenbank erst beim COMMIT, weil Fortschreibungen in mehreren Schritten entstehen. Ein Dienst
 * ruft jetztPruefen() am Ende seiner Transaktion auf: Dann kommt ein Verstoß sofort und gehört zu
 * genau diesem Vorgang (gleiches Vorgehen wie App\Kassenbuch\Kassenbuchregeln).
 */
final class Mandatsregeln
{
    /**
     * @param  int|null  $mandatId  nur dieses Mandat prüfen
     * @param  int|null  $bankverbindungId  nur die Mandate prüfen, die diese Bankverbindung nutzen
     *
     * Ohne Angabe gilt wie früher alles, was in der Transaktion offen ist. Mit Angabe prüft der Dienst direkt
     * die betroffenen Mandate (pruefe_sepa_mandat, dieselbe Regel). Das ist bei langen Transaktionen wie dem
     * Altdatenimport nötig: SET CONSTRAINTS … IMMEDIATE durchsucht jedes Mal die ganze Ereignisliste der
     * Transaktion, bei tausenden Mandaten wächst die Laufzeit dadurch quadratisch. Der COMMIT prüft weiter alles.
     */
    public static function jetztPruefen(?int $mandatId = null, ?int $bankverbindungId = null): void
    {
        if ($mandatId === null && $bankverbindungId === null) {
            DB::statement('SET CONSTRAINTS sepa_mandat_bankverbindung_pruefen IMMEDIATE');
            DB::statement('SET CONSTRAINTS sepa_mandat_bankverbindung_pruefen DEFERRED');

            return;
        }

        $mandate = $mandatId !== null ? [$mandatId] : array_map(
            fn (\stdClass $z): int => (int) $z->id,
            DB::select('select distinct sepa_mandat_id as id from sepa_mandat_zustand where bankverbindung_id = ?', [$bankverbindungId]),
        );
        foreach ($mandate as $id) {
            DB::select('select pruefe_sepa_mandat(?)', [$id]);
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Protokoll;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Support\Facades\DB;

/**
 * Zugriffsprotokoll (Fachkonzept 18.1, 18.3): Ansicht und Export sensibler Daten.
 *
 * Gelöscht wird nur über aufraeumen() nach den Fristen aus den Vereinsparametern datenschutz.zugriffsprotokoll_ansicht_tage
 * und datenschutz.zugriffsprotokoll_export_tage (17.4). Die Datenbankfunktion zugriffsprotokoll_aufraeumen hält selbst
 * mindestens 30 Tage bzw. ein Jahr ein.
 */
final class Zugriffe
{
    public static function export(?int $userId, string $gegenstand, ?int $partnerId = null, ?int $anzahl = null, ?string $zweck = null, ?string $empfaenger = null): void
    {
        self::anfuegen('export', $userId, $gegenstand, $partnerId, $anzahl, $zweck, $empfaenger);
    }

    public static function ansicht(?int $userId, string $gegenstand, ?int $partnerId = null): void
    {
        self::anfuegen('ansicht', $userId, $gegenstand, $partnerId, null, null, null);
    }

    private static function anfuegen(string $art, ?int $userId, string $gegenstand, ?int $partnerId, ?int $anzahl, ?string $zweck, ?string $empfaenger): void
    {
        DB::table('zugriffsprotokoll')->insert(['art' => $art, 'user_id' => $userId, 'gegenstand' => $gegenstand, 'partner_id' => $partnerId,
            'anzahl' => $anzahl, 'zweck' => blank($zweck) ? null : trim((string) $zweck), 'empfaenger' => blank($empfaenger) ? null : trim((string) $empfaenger)]);
    }

    /** @return int Anzahl gelöschter Einträge */
    public static function aufraeumen(): int
    {
        $parameter = app(Vereinsparameter::class);
        $heute = now()->toDateString();
        $zeile = DB::selectOne('select zugriffsprotokoll_aufraeumen(?, ?) as anzahl', [
            (int) $parameter->wert('datenschutz.zugriffsprotokoll_ansicht_tage', $heute),
            (int) $parameter->wert('datenschutz.zugriffsprotokoll_export_tage', $heute),
        ]);

        return (int) $zeile->anzahl;
    }
}

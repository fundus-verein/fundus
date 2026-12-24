<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

/**
 * Die gelesenen Felder eines KI-Vorschlags (Spalte `ki_vorschlag.felder`, jsonb).
 *
 * Seit E-43 (23.11.2026) stehen sie als JSON im Klartext. Darum spart das Änderungsprotokoll die Spalte aus
 * (Migration 2027_03_15_100000_ki_vorschlag): Dort bliebe der Inhalt sonst auch nach dem Leeren stehen.
 */
final class Vorschlagsfelder
{
    /** @param  array<string, mixed>  $daten */
    public static function schreiben(array $daten): string
    {
        return json_encode($daten, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
    }

    /** @return array<string, mixed> */
    public static function lesen(?string $roh): array
    {
        if ($roh === null || $roh === '') {
            return [];
        }
        $daten = json_decode($roh, true);

        /** @var array<string, mixed> */
        return is_array($daten) ? $daten : [];
    }
}

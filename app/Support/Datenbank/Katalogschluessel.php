<?php

declare(strict_types=1);

namespace App\Support\Datenbank;

use Illuminate\Support\Facades\DB;

/**
 * Schlüssel für einen neuen Eintrag in einem Katalog des Vereins (z. B. Dokumentklasse „Elternbrief“ →
 * `elternbrief`). Der Schlüssel wird einmal aus der Bezeichnung gebildet und bleibt dann, auch wenn
 * die Bezeichnung sich ändert: Verweise und das Änderungsprotokoll hängen daran.
 */
final class Katalogschluessel
{
    /** Kleinbuchstaben und Unterstrich, Umlaute ausgeschrieben; bei Gleichstand mit Zähler (_2, _3 …). */
    public static function neu(string $tabelle, string $bezeichnung): string
    {
        $text = strtr(mb_strtolower(trim($bezeichnung)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        $text = (string) transliterator_transliterate('Any-Latin; Latin-ASCII', $text);
        $basis = trim((string) preg_replace('/[^a-z]+/', '_', $text), '_');
        $basis = substr($basis !== '' ? $basis : 'eintrag', 0, 40);

        $schluessel = $basis;
        for ($i = 2; DB::table($tabelle)->where('schluessel', $schluessel)->exists(); $i++) {
            // Ziffern sind in manchen Katalogen nicht erlaubt (CHECK ^[a-z_]+$), darum Buchstaben-Zähler
            $schluessel = $basis.'_'.self::zaehler($i);
        }

        return $schluessel;
    }

    /** 2 → b, 27 → ab: nur Buchstaben. */
    private static function zaehler(int $n): string
    {
        $text = '';
        for ($n--; $n >= 0; $n = intdiv($n, 26) - 1) {
            $text = chr(97 + $n % 26).$text;
        }

        return $text;
    }
}

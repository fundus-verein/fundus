<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Kontrastverhältnis zweier Farben nach WCAG 2.1 (Erfolgskriterium 1.4.3, Fachkonzept 19: Stufe AA). Fundus nutzt es
 * für die Akzentfarbe des Vereins: Sie färbt Überschriften in Mails und Briefen auf weißem Grund, darum muss sie
 * gegen Weiß mindestens 4,5 : 1 erreichen. So kann sich kein Verein die Lesbarkeit in der Einrichtung verderben.
 */
final class Farbkontrast
{
    /** Mindestkontrast für normalen Text, Stufe AA */
    public const float AA = 4.5;

    /** Verhältnis von 1 (gleich) bis 21 (Schwarz auf Weiß) für Hexwerte wie „#1f5f8b“ */
    public static function verhaeltnis(string $farbe, string $grund = '#ffffff'): float
    {
        $hell = [self::leuchtdichte($farbe), self::leuchtdichte($grund)];

        return (max($hell) + 0.05) / (min($hell) + 0.05);
    }

    /** Relative Leuchtdichte nach WCAG 2.1 (sRGB) */
    private static function leuchtdichte(string $farbe): float
    {
        if (preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $farbe, $teile) !== 1) {
            throw new \InvalidArgumentException('Farbe als Hexwert wie #1f5f8b erwartet.');
        }
        [$r, $g, $b] = array_map(function (string $hex): float {
            $kanal = hexdec($hex) / 255;

            return $kanal <= 0.04045 ? $kanal / 12.92 : (($kanal + 0.055) / 1.055) ** 2.4;
        }, [$teile[1], $teile[2], $teile[3]]);

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }
}

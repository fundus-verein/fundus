<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

/**
 * Ist eine gescannte Seite praktisch leer (typisch: unbedruckte Rückseite beim Duplex-Scan)?
 *
 * Gezählt werden dunkle Bildpunkte im Inneren der Seite (ohne den Rand, dort liegen Scanschatten und
 * Lochungen). Ein bisschen Papierrauschen bleibt unter der Schwelle; schon eine Zeile Text, ein Stempel
 * oder eine Unterschrift liegt deutlich darüber. Im Zweifel gilt die Seite als nicht leer, denn eine
 * fälschlich weggelassene Seite wäre schlimmer als eine überflüssige (und der Mensch sieht beides).
 */
final class Leerseite
{
    /** Helligkeit (0 schwarz bis 255 weiß), unter der ein Punkt als „dunkel“ zählt */
    private const int DUNKEL = 110;

    /** Anteil dunkler Punkte, bis zu dem eine Seite noch leer heißt */
    private const float SCHWELLE = 0.0008;

    /** Rand, der nicht mitzählt, als Anteil der Seitenbreite bzw. -höhe */
    private const float RAND = 0.05;

    /** nur jeder n-te Punkt wird angesehen (reicht für die Schätzung, spart Zeit) */
    private const int SCHRITT = 3;

    public static function ist(string $bild): bool
    {
        $seite = @imagecreatefrompng($bild);
        if ($seite === false) {
            return false;
        }
        imagepalettetotruecolor($seite);
        $breite = imagesx($seite);
        $hoehe = imagesy($seite);

        $dunkel = 0;
        $gesamt = 0;
        for ($y = (int) ($hoehe * self::RAND); $y < (int) ($hoehe * (1 - self::RAND)); $y += self::SCHRITT) {
            for ($x = (int) ($breite * self::RAND); $x < (int) ($breite * (1 - self::RAND)); $x += self::SCHRITT) {
                $farbe = imagecolorat($seite, $x, $y);
                $helligkeit = ((($farbe >> 16) & 0xFF) + (($farbe >> 8) & 0xFF) + ($farbe & 0xFF)) / 3;
                $gesamt++;
                if ($helligkeit < self::DUNKEL) {
                    $dunkel++;
                }
            }
        }

        return $gesamt > 0 && ($dunkel / $gesamt) < self::SCHWELLE;
    }
}

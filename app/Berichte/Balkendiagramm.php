<?php

declare(strict_types=1);

namespace App\Berichte;

/**
 * Gestapelte Säulen über die Zeit (Fachkonzept 16, Vermögensstatistik: Geldvermögen je Monatsende, davon gebunden
 * und frei). Eine Achse, dünne Säulen mit 2 px Abstand, Legende ab zwei Reihen, Tooltip je Säule mit allen Werten.
 */
final class Balkendiagramm implements Diagramm
{
    private const int BREITE = 1180;

    private const int HOEHE = 260;

    private const int RAND_LINKS = 90;

    private const int RAND_UNTEN = 28;

    private const int RAND_OBEN = 28;

    /**
     * @param  list<array{0: string, 1: string}>  $reihen  je Reihe [Bezeichnung, Farbe], von unten nach oben gestapelt
     * @param  list<array{0: string, 1: list<float>}>  $punkte  je Säule [Beschriftung, Werte je Reihe]
     */
    public function __construct(
        private readonly string $titel,
        private readonly array $reihen,
        private readonly array $punkte,
    ) {}

    public function titel(): string
    {
        return $this->titel;
    }

    public function svg(?\Closure $verweisZuUrl = null): string
    {
        $summen = array_map(fn (array $p): float => array_sum(array_map(fn (float $w): float => max(0.0, $w), $p[1])), $this->punkte);
        $groesste = max([1.0, ...$summen]);
        $teilung = self::teilung($groesste);
        $oben = $teilung * ceil($groesste / $teilung);
        $flaeche = self::HOEHE - self::RAND_UNTEN - self::RAND_OBEN;
        $mass = $flaeche / $oben;
        $breite = (self::BREITE - self::RAND_LINKS - 10) / max(1, count($this->punkte));
        $saeule = max(4.0, min(36.0, $breite * 0.6));
        $grund = self::HOEHE - self::RAND_UNTEN;

        $teile = [];
        // Gitter und Achse: zurückhaltend grau
        for ($w = 0.0; $w <= $oben + 0.01; $w += $teilung) {
            $yy = $grund - $w * $mass;
            $teile[] = sprintf('<line x1="%d" x2="%d" y1="%.1f" y2="%.1f" stroke="#e5e7eb" stroke-width="1"/>', self::RAND_LINKS, self::BREITE - 10, $yy, $yy);
            $teile[] = sprintf('<text x="%d" y="%.1f" text-anchor="end" font-size="11" fill="#6b7280">%s</text>', self::RAND_LINKS - 6, $yy + 4, self::e(self::kurz($w)));
        }
        foreach ($this->punkte as $i => [$beschriftung, $werte]) {
            $xx = self::RAND_LINKS + $i * $breite + ($breite - $saeule) / 2;
            $yy = $grund;
            $tip = [$beschriftung];
            foreach ($werte as $r => $w) {
                $tip[] = $this->reihen[$r][0].': '.Sankey::euro($w);
                if ($w <= 0) {
                    continue;
                }
                $hh = $w * $mass;
                // 2 px Abstand zwischen gestapelten Teilen
                $teile[] = sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="%d" fill="%s"/>',
                    $xx, $yy - $hh + ($r > 0 ? 2 : 0), $saeule, max(0.5, $hh - ($r > 0 ? 2 : 0)), $r === count($werte) - 1 ? 3 : 0, $this->reihen[$r][1]);
                $yy -= $hh;
            }
            if (count($werte) > 1) {
                $tip[] = 'Summe: '.Sankey::euro($summen[$i]);
            }
            // Trefferfläche über die ganze Spalte, größer als die Säule
            $teile[] = sprintf('<rect x="%.1f" y="%d" width="%.1f" height="%d" fill="transparent"><title>%s</title></rect>',
                self::RAND_LINKS + $i * $breite, self::RAND_OBEN, $breite, $flaeche, self::e(implode("\n", $tip)));
            $teile[] = sprintf('<text x="%.1f" y="%d" text-anchor="middle" font-size="11" fill="#6b7280">%s</text>',
                $xx + $saeule / 2, self::HOEHE - 10, self::e($beschriftung));
        }
        // Legende oben links, ab zwei Reihen
        if (count($this->reihen) > 1) {
            $lx = self::RAND_LINKS;
            foreach ($this->reihen as [$name, $farbe]) {
                $teile[] = sprintf('<rect x="%d" y="6" width="10" height="10" rx="2" fill="%s"/><text x="%d" y="15" font-size="12" fill="#1f2937">%s</text>',
                    $lx, $farbe, $lx + 14, self::e($name));
                $lx += 24 + (int) (mb_strlen($name) * 7);
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.self::BREITE.' '.self::HOEHE.'" width="100%" font-family="Inter, sans-serif" role="img" aria-label="'
            .self::e($this->titel).'"><title>'.self::e($this->titel).'</title>'.implode('', $teile).'</svg>';
    }

    /** Eine runde Teilung der Achse mit vier bis sechs Linien */
    public static function teilung(float $groesste): float
    {
        $roh = $groesste / 5;
        $zehner = 10 ** floor(log10($roh));
        foreach ([1, 2, 2.5, 5, 10] as $f) {
            if ($f * $zehner >= $roh) {
                return $f * $zehner;
            }
        }

        return 10 * $zehner;
    }

    public static function kurz(float $wert): string
    {
        return $wert >= 10000 ? number_format($wert / 1000, 0, ',', '.').' Tsd. €' : number_format($wert, 0, ',', '.').' €';
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}

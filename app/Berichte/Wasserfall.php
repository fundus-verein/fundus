<?php

declare(strict_types=1);

namespace App\Berichte;

/**
 * Wasserfall (Brückendiagramm, Fachkonzept 16, 6.12.2026): wie aus dem Anfangsbestand der Endbestand wird.
 * Summen (Anfangs-, Endbestand) stehen auf der Grundlinie, jede Veränderung setzt am Stand davor an; eine gestrichelte
 * Linie trägt den Stand zur nächsten Säule. Eine Summe kann in Teile zerfallen (Endbestand: gebunden und frei).
 *
 * Das Vorzeichen steht immer als Zahl über der Säule, die Farbe ist nie das einzige Merkmal. Jede Säule hat einen
 * Titel (Tooltip) und, wo es Buchungen dahinter gibt, einen Link darauf (Prüfpfad, 10.14).
 */
final class Wasserfall implements Diagramm
{
    public const string SUMME = 'summe';

    public const string VERAENDERUNG = 'veraenderung';

    private const int BREITE = 1180;

    private const int HOEHE = 300;

    private const int RAND_LINKS = 90;

    private const int RAND_OBEN = 34;

    /** Platz für bis zu drei Zeilen Beschriftung unter der Achse */
    private const int RAND_UNTEN = 52;

    private const string SUMMENFARBE = '#6b7280';

    private const string TEXT = '#1f2937';

    private const string NEBEN = '#6b7280';

    /** @var list<array{text: string, betrag: float, art: string, farbe: string, verweis: ?array<string, mixed>, teile: list<array{0: string, 1: float, 2: string}>}> */
    private array $stufen = [];

    public function __construct(private readonly string $titel) {}

    public function titel(): string
    {
        return $this->titel;
    }

    /**
     * Eine Summe auf der Grundlinie, wahlweise in Teile gestapelt (von unten nach oben). Teile gibt es nur bei einer
     * positiven Summe; Teile ohne Betrag fallen weg.
     *
     * @param  string  $text  Beschriftung; „\n“ trennt Zeilen
     * @param  list<array{0: string, 1: float, 2: string}>  $teile  je Teil [Bezeichnung, Betrag, Farbe]
     */
    public function summe(string $text, float $betrag, array $teile = []): self
    {
        $teile = $betrag > 0 ? array_values(array_filter($teile, fn (array $t): bool => round($t[1], 2) > 0)) : [];
        $this->stufen[] = ['text' => $text, 'betrag' => round($betrag, 2), 'art' => self::SUMME, 'farbe' => self::SUMMENFARBE, 'verweis' => null, 'teile' => $teile];

        return $this;
    }

    /**
     * Eine Veränderung (positiv = Zugang, negativ = Abgang); 0 wird übergangen.
     *
     * @param  array<string, mixed>|null  $verweis  Prüfpfad auf die Buchungen dahinter
     */
    public function veraenderung(string $text, float $betrag, string $farbe, ?array $verweis = null): self
    {
        $betrag = round($betrag, 2);
        if ($betrag !== 0.0) {
            $this->stufen[] = ['text' => $text, 'betrag' => $betrag, 'art' => self::VERAENDERUNG, 'farbe' => $farbe, 'verweis' => $verweis, 'teile' => []];
        }

        return $this;
    }

    /** @return list<array{text: string, betrag: float, art: string, farbe: string, verweis: ?array<string, mixed>, teile: list<array{0: string, 1: float, 2: string}>}> */
    public function stufen(): array
    {
        return $this->stufen;
    }

    public function svg(?\Closure $verweisZuUrl = null): string
    {
        // Von–bis jeder Säule
        $lauf = 0.0;
        $spannen = [];
        foreach ($this->stufen as $i => $s) {
            if ($s['art'] === self::SUMME) {
                $spannen[$i] = [0.0, $s['betrag']];
                $lauf = $s['betrag'];
            } else {
                $spannen[$i] = [$lauf, $lauf + $s['betrag']];
                $lauf += $s['betrag'];
            }
        }
        // Legende in einer eigenen Zeile über der Fläche, wenn eine Summe in Teile zerfällt
        $legende = [];
        foreach ($this->stufen as $s) {
            foreach ($s['teile'] as [$name, $betrag, $farbe]) {
                $legende[$name] = [$farbe, $betrag];
            }
        }
        $kopf = self::RAND_OBEN + ($legende === [] ? 0 : 14);
        $alle = array_merge([0.0], ...array_values($spannen));
        $teilung = Balkendiagramm::teilung(max(1.0, max($alle) - min($alle)));
        $unten = $teilung * floor(min($alle) / $teilung);
        $oben = $teilung * ceil(max($alle) / $teilung);
        $flaeche = self::HOEHE - $kopf - self::RAND_UNTEN;
        $mass = $flaeche / max(0.01, $oben - $unten);
        $yWert = fn (float $w): float => self::HOEHE - self::RAND_UNTEN - ($w - $unten) * $mass;

        $teile = [];
        for ($w = $unten; $w <= $oben + 0.01; $w += $teilung) {
            $yy = $yWert($w);
            $teile[] = sprintf('<line x1="%d" x2="%d" y1="%.1f" y2="%.1f" stroke="%s" stroke-width="1"/>',
                self::RAND_LINKS, self::BREITE - 10, $yy, $yy, abs($w) < 0.005 ? '#9ca3af' : '#e5e7eb');
            $teile[] = sprintf('<text x="%d" y="%.1f" text-anchor="end" font-size="11" fill="%s">%s</text>',
                self::RAND_LINKS - 6, $yy + 4, self::NEBEN, self::e(Balkendiagramm::kurz($w)));
        }

        $anzahl = max(1, count($this->stufen));
        $platz = (self::BREITE - self::RAND_LINKS - 10) / $anzahl;
        $saeule = max(8.0, min(72.0, $platz * 0.64));
        $zeichen = max(6, (int) floor($platz / 5.0));
        $zahl = 'style="font-variant-numeric: tabular-nums"';
        foreach ($this->stufen as $i => $s) {
            [$von, $bis] = $spannen[$i];
            $xx = self::RAND_LINKS + $i * $platz + ($platz - $saeule) / 2;
            $yOben = $yWert(max($von, $bis));
            $hoehe = max(1.5, abs($yWert($von) - $yWert($bis)));
            $titel = str_replace("\n", ' ', $s['text']).': '.($s['art'] === self::VERAENDERUNG && $s['betrag'] > 0 ? '+' : '').Sankey::euro($s['betrag']);

            if ($s['teile'] !== []) {
                // Gestapelte Teile mit 2 px Abstand, der oberste mit runden Ecken
                $basis = $yWert(0.0);
                foreach ($s['teile'] as $t => [$name, $betrag, $farbe]) {
                    if ($betrag <= 0) {
                        continue;
                    }
                    $hh = $betrag * $mass;
                    $teile[] = sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="%d" fill="%s"><title>%s</title></rect>',
                        $xx, $basis - $hh + ($t > 0 ? 2 : 0), $saeule, max(0.5, $hh - ($t > 0 ? 2 : 0)), $t === count($s['teile']) - 1 ? 3 : 0, $farbe,
                        self::e($name.': '.Sankey::euro($betrag)));
                    $basis -= $hh;
                }
            } else {
                $abgang = $s['art'] === self::VERAENDERUNG && $s['betrag'] < 0;
                $rect = sprintf('<rect class="wasserfall-saeule" x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="3" fill="%s"%s><title>%s</title></rect>',
                    $xx, $yOben, $saeule, $hoehe, $s['farbe'], $abgang ? ' fill-opacity="0.55"' : '', self::e($titel));
                $url = $s['verweis'] !== null && $verweisZuUrl !== null ? $verweisZuUrl($s['verweis']) : null;
                $teile[] = $url !== null ? '<a href="'.self::e($url).'">'.$rect.'</a>' : $rect;
            }
            // Verbindungslinie auf Höhe des neuen Stands zur nächsten Säule
            if ($i < $anzahl - 1) {
                $teile[] = sprintf('<line x1="%.1f" x2="%.1f" y1="%.1f" y2="%.1f" stroke="#9ca3af" stroke-dasharray="3 3"/>',
                    $xx + $saeule, $xx + $platz, $yWert($bis), $yWert($bis));
            }
            // Betrag über der Säule, Veränderungen mit Vorzeichen
            $vorzeichen = $s['betrag'] < 0 ? '−' : ($s['art'] === self::VERAENDERUNG ? '+' : '');
            $teile[] = sprintf('<text class="wasserfall-text" x="%.1f" y="%.1f" text-anchor="middle" font-size="11" font-weight="600" fill="%s" %s>%s</text>',
                $xx + $saeule / 2, $yOben - 5, self::TEXT, $zahl, self::e($vorzeichen.Sankey::euro(abs($s['betrag']))));
            // Beschriftung unter der Achse: erste Zeile dunkel, darunter umbrochen und grau, höchstens drei Zeilen
            $zeilen = self::umbrechen($s['text'], $zeichen);
            $spans = [];
            foreach ($zeilen as $z => $zeile) {
                $spans[] = sprintf('<tspan x="%.1f" dy="%d"%s>%s</tspan>', $xx + $saeule / 2, $z === 0 ? 0 : 12,
                    $z === 0 ? '' : ' fill="'.self::NEBEN.'" font-size="10"', self::e($zeile));
            }
            $teile[] = sprintf('<text class="wasserfall-text" x="%.1f" y="%d" text-anchor="middle" font-size="11" fill="%s"><title>%s</title>%s</text>',
                $xx + $saeule / 2, self::HOEHE - self::RAND_UNTEN + 16, self::TEXT, self::e($titel), implode('', $spans));
        }

        $lx = self::RAND_LINKS;
        foreach ($legende as $name => [$farbe, $betrag]) {
            $text = $name.' '.Sankey::euro($betrag);
            $teile[] = sprintf('<rect x="%d" y="4" width="10" height="10" rx="2" fill="%s"/><text class="wasserfall-text" x="%d" y="13" font-size="11" fill="%s">%s</text>',
                $lx, $farbe, $lx + 14, self::TEXT, self::e($text));
            $lx += 30 + (int) (mb_strlen($text) * 6.2);
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.self::BREITE.' '.self::HOEHE.'" width="100%" font-family="Inter, sans-serif" role="img" aria-label="'
            .self::e($this->titel).'"><title>'.self::e($this->titel).'</title>'.implode('', $teile).'</svg>';
    }

    /**
     * Die erste Zeile bleibt, was danach kommt, wird an Wortgrenzen auf die Breite einer Säule umbrochen; was nicht in
     * drei Zeilen passt, wird gekürzt (der volle Text steht im Tooltip).
     *
     * @return list<string>
     */
    private static function umbrechen(string $text, int $zeichen): array
    {
        $teile = explode("\n", $text);
        $zeilen = [self::kuerzen(array_shift($teile), $zeichen)];
        foreach ($teile as $teil) {
            $zeile = '';
            foreach (preg_split('/\s+/', trim($teil)) ?: [] as $wort) {
                if ($zeile !== '' && mb_strlen($zeile.' '.$wort) > $zeichen) {
                    $zeilen[] = $zeile;
                    $zeile = $wort;
                } else {
                    $zeile = $zeile === '' ? $wort : $zeile.' '.$wort;
                }
            }
            $zeilen[] = $zeile;
        }
        if (count($zeilen) > 3) {
            $zeilen = [...array_slice($zeilen, 0, 2), $zeilen[2].'…'];
        }

        return array_map(fn (string $z): string => self::kuerzen($z, $zeichen), $zeilen);
    }

    private static function kuerzen(string $text, int $laenge): string
    {
        return mb_strlen($text) > $laenge ? mb_substr($text, 0, $laenge - 1).'…' : $text;
    }

    private static function e(string $text): string
    {
        return htmlspecialchars($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}

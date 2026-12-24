<?php

declare(strict_types=1);

namespace App\Berichte;

/**
 * Sankey-Diagramm (Fachkonzept 16, Vermögensstatistik): Knoten in Spalten, Flüsse als Bänder, deren Breite dem Betrag
 * entspricht. Die Knoten stehen in der Reihenfolge, in der sie angelegt werden; die Bänder sind an jedem Knoten nach
 * der Lage des Gegenübers sortiert, damit sie sich möglichst wenig kreuzen.
 *
 * Gestaltung (6.12.2026): Die Randspalten sind beschriftet wie eine Tabellenzeile (Name und rechtsbündiger
 * Betrag, einzeilig), die Knoten der Mittelspalten tragen ihren Namen darüber, damit keine Beschriftung auf einem
 * Band liegt. Die Skala bleibt linear, weil sich Bänder an jedem Knoten addieren müssen; damit kleine Flüsse sichtbar
 * bleiben, ist jedes Band mindestens {@see self::MINDESTBAND} breit.
 *
 * Zugänglichkeit: Jeder Knoten und jedes Band hat einen Titel mit Betrag (Tooltip, Bildschirmleser), alle Knoten
 * sind beschriftet, die Farbe ist nie das einzige Merkmal. Dieselben Zahlen stehen in den Tabellen darunter.
 */
final class Sankey implements Diagramm
{
    private const int BREITE = 1180;

    private const int KNOTENBREITE = 10;

    private const int ABSTAND = 6;

    /** Breite der Randspalten für Name und Betrag */
    private const int RAND = 270;

    /** Breite der Betragsspalte in einer Randbeschriftung */
    private const int BETRAG = 84;

    /** Höhe einer einzeiligen Beschriftung: so viel Platz braucht ein Knoten in einer Randspalte mindestens */
    private const float ZEILE = 16.0;

    /** Platz über einem Knoten der Mittelspalten für seinen Namen */
    private const float KOPF = 18.0;

    private const float MINDESTBAND = 2.0;

    /** Höhe des gestauchten Vermögensstroms in Pixeln (alle gestauchten Bänder zusammen, Anteil 1,0) */
    private const float STROM = 48.0;

    private const string TEXT = '#1f2937';

    private const string NEBEN = '#6b7280';

    /** @var array<string, array{text: string, spalte: int, farbe: string, neben: bool}> */
    private array $knoten = [];

    /** @var list<array{von: string, nach: string, betrag: float, verweis: ?array<string, mixed>, farbe: ?string, gestaucht: ?float}> */
    private array $fluesse = [];

    /** @var list<string> Kennzahlen über dem Diagramm, je eine Zeile (10.12.2026: frei verfügbares Vermögen) */
    private array $kopfzeilen = [];

    public function __construct(private readonly string $titel, private readonly int $spalten) {}

    public function titel(): string
    {
        return $this->titel;
    }

    /** @param  bool  $neben  Rechengröße statt Posten (Fehlbetrag, Überschuss): Beschriftung grau */
    public function knoten(string $schluessel, string $text, int $spalte, string $farbe, bool $neben = false): self
    {
        $this->knoten[$schluessel] = ['text' => $text, 'spalte' => $spalte, 'farbe' => $farbe, 'neben' => $neben];

        return $this;
    }

    /**
     * Ein Fluss; Beträge ≤ 0 werden übergangen (ein Sankey zeigt nur Mengen).
     *
     * @param  array<string, mixed>|null  $verweis  Prüfpfad auf die Buchungen hinter dem Fluss
     * @param  string|null  $farbe  Farbe des Bandes; sonst die des Quellknotens
     * @param  float|null  $gestaucht  Anteil an der Höhe des gestauchten Stroms (11.12.2026): Das Band ist nicht
     *                                 maßstäblich, sondern so dick wie dieser Anteil von {@see self::STROM}, höchstens so dick
     *                                 wie maßstäblich, und trägt ein Bruchzeichen (≈). Für den Bestand, der unverändert durch
     *                                 den Zeitraum läuft und sonst das Bild beherrschte.
     */
    public function fluss(string $von, string $nach, float $betrag, ?array $verweis = null, ?string $farbe = null, ?float $gestaucht = null): self
    {
        $betrag = round($betrag, 2);
        if ($betrag > 0 && isset($this->knoten[$von], $this->knoten[$nach])) {
            $this->fluesse[] = ['von' => $von, 'nach' => $nach, 'betrag' => $betrag, 'verweis' => $verweis, 'farbe' => $farbe, 'gestaucht' => $gestaucht];
        }

        return $this;
    }

    /**
     * Zeilen über dem Diagramm, Teil des SVG, damit sie auch im PDF stehen.
     *
     * @param  list<string>  $zeilen
     */
    public function kopfzeilen(array $zeilen): self
    {
        $this->kopfzeilen = $zeilen;

        return $this;
    }

    /** @return list<string> */
    public function kopf(): array
    {
        return $this->kopfzeilen;
    }

    /** @return list<array{von: string, nach: string, betrag: float, verweis: ?array<string, mixed>, farbe: ?string, gestaucht: ?float}> */
    public function fluesse(): array
    {
        return $this->fluesse;
    }

    /** Wert eines Knotens: das Größere aus Zu- und Abfluss (Randknoten haben nur eines davon) */
    public function wert(string $schluessel): float
    {
        $rein = $raus = 0.0;
        foreach ($this->fluesse as $f) {
            if ($f['nach'] === $schluessel) {
                $rein += $f['betrag'];
            }
            if ($f['von'] === $schluessel) {
                $raus += $f['betrag'];
            }
        }

        return round(max($rein, $raus), 2);
    }

    public function leer(): bool
    {
        return $this->fluesse === [];
    }

    public function svg(?\Closure $verweisZuUrl = null): string
    {
        if ($this->leer()) {
            return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.self::BREITE.' 40" width="100%" role="img" aria-label="'.self::e($this->titel).'">'
                .'<text x="0" y="24" font-family="Inter, sans-serif" font-size="13" fill="#6b7280">Im gewählten Zeitraum gibt es keine Bewegungen.</text></svg>';
        }
        $letzte = max(1, $this->spalten - 1);

        // Nur Knoten mit Fluss; je Spalte in Anlagereihenfolge
        $werte = [];
        $spalten = array_fill(0, $this->spalten, []);
        foreach ($this->knoten as $k => $n) {
            $w = $this->wert($k);
            if ($w > 0) {
                $werte[$k] = $w;
                $spalten[$n['spalte']][] = $k;
            }
        }
        $mitte = fn (int $s): bool => $s > 0 && $s < $letzte;
        $mitStrom = array_filter($this->fluesse, fn (array $f): bool => $f['gestaucht'] !== null) !== [];

        // Maßstab: Die vollste Spalte füllt die Zielhöhe; Abstände und Köpfe gehen vorher ab. Gestauchte Bänder zählen
        // mit ihrer festen Höhe, nicht mit ihrem Betrag (sonst bestimmte der Bestand den Maßstab).
        $meiste = max([1, ...array_map(count(...), $spalten)]);
        $ziel = max(240.0, min(560.0, 20.0 * $meiste + 150.0)) + ($mitStrom ? self::STROM : 0.0);
        $massWert = [];
        $festWert = [];
        foreach (array_keys($werte) as $k) {
            $rein = $raus = $reinFest = $rausFest = 0.0;
            foreach ($this->fluesse as $f) {
                $gestaucht = $f['gestaucht'] !== null;
                if ($f['nach'] === $k) {
                    $gestaucht ? $reinFest += $f['gestaucht'] * self::STROM : $rein += $f['betrag'];
                }
                if ($f['von'] === $k) {
                    $gestaucht ? $rausFest += $f['gestaucht'] * self::STROM : $raus += $f['betrag'];
                }
            }
            $massWert[$k] = max($rein, $raus);
            $festWert[$k] = max($reinFest, $rausFest);
        }
        $mass = INF;
        foreach ($spalten as $s => $ks) {
            if ($ks === []) {
                continue;
            }
            $fest = self::ABSTAND * (count($ks) - 1) + ($mitte($s) ? self::KOPF * count($ks) : 0.0)
                + array_sum(array_map(fn (string $k): float => $festWert[$k], $ks));
            $summe = array_sum(array_map(fn (string $k): float => $massWert[$k], $ks));
            $mass = min($mass, max(20.0, $ziel - $fest) / max(0.01, $summe));
        }

        // Bandbreiten mit Mindestbreite; ein gestauchtes Band nie dicker als maßstäblich; ein Knoten ist so hoch wie
        // seine Bänder auf der volleren Seite
        $dicke = array_map(fn (array $f): float => $f['gestaucht'] !== null
            ? max(self::MINDESTBAND, min($f['gestaucht'] * self::STROM, $f['betrag'] * $mass))
            : max(self::MINDESTBAND, $f['betrag'] * $mass), $this->fluesse);
        $hoch = [];
        foreach ($werte as $k => $w) {
            $rein = $raus = 0.0;
            foreach ($this->fluesse as $i => $f) {
                $rein += $f['nach'] === $k ? $dicke[$i] : 0.0;
                $raus += $f['von'] === $k ? $dicke[$i] : 0.0;
            }
            $hoch[$k] = max($rein, $raus);
        }

        // Lage der Knoten: gestapelt, jede Spalte senkrecht mittig zur höchsten
        $x = [];
        $y = [];
        $ausdehnung = [];
        $schritt = (self::BREITE - 2 * self::RAND - self::KNOTENBREITE) / $letzte;
        foreach ($spalten as $s => $ks) {
            $oben = 0.0;
            foreach ($ks as $k) {
                $kopf = $mitte($s) ? self::KOPF : 0.0;
                $platz = $mitte($s) ? $hoch[$k] : max(self::ZEILE, $hoch[$k]);
                $x[$k] = self::RAND + $s * $schritt;
                $y[$k] = $oben + $kopf + ($platz - $hoch[$k]) / 2;
                $oben += $kopf + $platz + self::ABSTAND;
            }
            $ausdehnung[$s] = max(0.0, $oben - self::ABSTAND);
        }
        $hoehe = max([0.0, ...$ausdehnung]);
        foreach ($spalten as $s => $ks) {
            // Mit Vermögensstrom stehen die Randspalten unten bündig (der Strom läuft waagerecht unten durch) und die
            // Mittelspalten oben (der Strom läuft unter ihnen hindurch); sonst ist jede Spalte senkrecht mittig
            $versatz = ! $mitStrom ? ($hoehe - $ausdehnung[$s]) / 2 : ($mitte($s) ? 0.0 : $hoehe - $ausdehnung[$s]);
            foreach ($ks as $k) {
                $y[$k] += 4 + $versatz;
            }
        }
        $hoehe = (int) ceil($hoehe + 8);

        // Bänder: an der Quelle nach Lage des Ziels, am Ziel nach Lage der Quelle sortiert
        $reihe = array_keys($this->fluesse);
        $ausgang = $reihe;
        usort($ausgang, fn (int $a, int $b): int => [$y[$this->fluesse[$a]['nach']] ?? 0, $a] <=> [$y[$this->fluesse[$b]['nach']] ?? 0, $b]);
        $eingang = $reihe;
        usort($eingang, fn (int $a, int $b): int => [$y[$this->fluesse[$a]['von']] ?? 0, $a] <=> [$y[$this->fluesse[$b]['von']] ?? 0, $b]);
        $versatzAus = $versatzEin = [];
        $belegtAus = $belegtEin = [];
        foreach ($ausgang as $i) {
            $k = $this->fluesse[$i]['von'];
            $versatzAus[$i] = $belegtAus[$k] ?? 0.0;
            $belegtAus[$k] = $versatzAus[$i] + $dicke[$i];
        }
        foreach ($eingang as $i) {
            $k = $this->fluesse[$i]['nach'];
            $versatzEin[$i] = $belegtEin[$k] ?? 0.0;
            $belegtEin[$k] = $versatzEin[$i] + $dicke[$i];
        }

        $teile = [];
        foreach ($this->fluesse as $i => $f) {
            $x0 = $x[$f['von']] + self::KNOTENBREITE;
            $x1 = $x[$f['nach']];
            $y0 = $y[$f['von']] + $versatzAus[$i];
            $y1 = $y[$f['nach']] + $versatzEin[$i];
            $d = $dicke[$i];
            $m = ($x0 + $x1) / 2;
            $pfad = sprintf('M%.1f %.1fC%.1f %.1f %.1f %.1f %.1f %.1fL%.1f %.1fC%.1f %.1f %.1f %.1f %.1f %.1fZ',
                $x0, $y0, $m, $y0, $m, $y1, $x1, $y1, $x1, $y1 + $d, $m, $y1 + $d, $m, $y0 + $d, $x0, $y0 + $d);
            $titel = $this->knoten[$f['von']]['text'].' → '.$this->knoten[$f['nach']]['text'].': '.self::euro($f['betrag']);
            $band = '<path class="sankey-band" d="'.$pfad.'" fill="'.($f['farbe'] ?? $this->knoten[$f['von']]['farbe']).'" fill-opacity="0.4">'
                .'<title>'.self::e($titel).'</title></path>';
            $url = $f['verweis'] !== null && $verweisZuUrl !== null ? $verweisZuUrl($f['verweis']) : null;
            $teile[] = $url !== null ? '<a href="'.self::e($url).'">'.$band.'</a>' : $band;
            if ($f['gestaucht'] !== null && $d < $f['betrag'] * $mass - 0.5) {
                // Bruchzeichen in der Mitte: zwei schräge Striche mit weißem Rand, wie ein Achsenbruch
                $ym = ($y0 + $y1) / 2;
                foreach ([-6, 6] as $dx) {
                    $strich = sprintf('M%.1f %.1fl8 %.1f', $m + $dx - 4, $ym - 3, $d + 6);
                    $teile[] = '<path d="'.$strich.'" stroke="#ffffff" stroke-width="5"/><path class="sankey-bruch" d="'.$strich.'" stroke="'.self::NEBEN.'" stroke-width="1.2"/>';
                }
            }
        }

        $zahl = 'style="font-variant-numeric: tabular-nums"';
        foreach ($werte as $k => $w) {
            $n = $this->knoten[$k];
            $s = $n['spalte'];
            $titel = self::e($n['text'].': '.self::euro($w));
            $teile[] = sprintf('<rect x="%.1f" y="%.1f" width="%d" height="%.1f" rx="2" fill="%s"><title>%s</title></rect>',
                $x[$k], $y[$k], self::KNOTENBREITE, $hoch[$k], $n['farbe'], $titel);
            $klasse = 'sankey-text'.($n['neben'] ? ' sankey-neben' : '');
            $farbe = $n['neben'] ? self::NEBEN : self::TEXT;
            $mittig = $y[$k] + $hoch[$k] / 2 + 4;
            if ($s === 0) {
                // Links wie eine Tabellenzeile: Name am Rand, Betrag rechtsbündig vor dem Knoten
                $teile[] = sprintf('<text class="%s" x="0" y="%.1f" font-size="12" fill="%s"><title>%s</title>%s</text>',
                    $klasse, $mittig, $farbe, $titel, self::e(self::kuerzen($n['text'], 28)));
                $teile[] = sprintf('<text class="%s" x="%.1f" y="%.1f" text-anchor="end" font-size="12" fill="%s" %s>%s</text>',
                    $klasse, $x[$k] - 8, $mittig, $farbe, $zahl, self::e(self::euro($w)));
            } elseif ($s === $letzte) {
                // Rechts gespiegelt: Betrag rechtsbündig in eigener Spalte, dann der Name. Höchstens 25 Zeichen: In der
                // Hausschrift Inter (E-56) sind die Buchstaben breiter, 28 liefen über den Rand
                $teile[] = sprintf('<text class="%s" x="%.1f" y="%.1f" text-anchor="end" font-size="12" fill="%s" %s>%s</text>',
                    $klasse, $x[$k] + self::KNOTENBREITE + 8 + self::BETRAG, $mittig, $farbe, $zahl, self::e(self::euro($w)));
                $teile[] = sprintf('<text class="%s" x="%.1f" y="%.1f" font-size="12" fill="%s"><title>%s</title>%s</text>',
                    $klasse, $x[$k] + self::KNOTENBREITE + 18 + self::BETRAG, $mittig, $farbe, $titel, self::e(self::kuerzen($n['text'], 25)));
            } else {
                // Mittelspalten: Name und Betrag über dem Knoten, mit Halo, falls ein Band darunter durchläuft
                $teile[] = sprintf('<text class="%s" x="%.1f" y="%.1f" text-anchor="middle" font-size="12" fill="%s" stroke="#ffffff" stroke-width="4" stroke-opacity="0.9" paint-order="stroke">'
                    .'<tspan font-weight="600">%s</tspan> <tspan fill="%s" %s>%s</tspan></text>',
                    $klasse.' sankey-halo', $x[$k] + self::KNOTENBREITE / 2, $y[$k] - 5, $farbe, self::e(self::kuerzen($n['text'], 34)), self::NEBEN, $zahl, self::e(self::euro($w)));
            }
        }

        // Kennzahlzeilen oben, das Diagramm darunter verschoben
        $kopf = '';
        foreach ($this->kopfzeilen as $i => $zeile) {
            $kopf .= sprintf('<text class="sankey-text%s" x="0" y="%d" font-size="13"%s fill="%s">%s</text>',
                $i === 0 ? '' : ' sankey-neben', 14 + 18 * $i, $i === 0 ? ' font-weight="600"' : '', $i === 0 ? self::TEXT : self::NEBEN, self::e($zeile));
        }
        $versatz = $this->kopfzeilen === [] ? 0 : 18 * count($this->kopfzeilen) + 8;

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.self::BREITE.' '.($hoehe + $versatz).'" width="100%" font-family="Inter, sans-serif" role="img" aria-label="'
            .self::e($this->titel).'"><title>'.self::e($this->titel).'</title>'.$kopf
            .($versatz > 0 ? '<g transform="translate(0 '.$versatz.')">'.implode('', $teile).'</g>' : implode('', $teile)).'</svg>';
    }

    public static function euro(float $betrag): string
    {
        return number_format($betrag, 2, ',', '.').' €';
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

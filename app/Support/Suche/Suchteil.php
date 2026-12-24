<?php

declare(strict_types=1);

namespace App\Support\Suche;

/**
 * Ein Wort der Suchsprache (Suchmuster), schon in Suchform: was gesucht wird und wie.
 *
 * art: enthaelt, muster (mit * oder ?), genau (=), unscharf (~), bereich (>, <, ..), leer ((leer)).
 */
final readonly class Suchteil
{
    private function __construct(
        public string $art,
        public string $wert,
        public bool $negiert,
        public string $roh,
        public bool $wortfolge = false,
    ) {}

    public static function aus(string $wort): ?self
    {
        $negiert = false;
        if (mb_strlen($wort) > 1 && str_starts_with($wort, '-') && ! is_numeric($wort)) {
            $negiert = true;
            $wort = mb_substr($wort, 1);
        }
        $art = null;
        if (str_starts_with($wort, '=') || str_starts_with($wort, '~')) {
            $art = $wort[0] === '=' ? 'genau' : 'unscharf';
            $wort = mb_substr($wort, 1);
        }
        $wortfolge = str_starts_with($wort, '"');
        $wort = trim($wort, '"');
        if ($wort === '') {
            return null;
        }
        if ($art === null) {
            $art = match (true) {
                mb_strtolower($wort) === '(leer)' => 'leer',
                preg_match('/^(>=|<=|>|<)./u', $wort) === 1, str_contains($wort, '..') && preg_match('/\d/', $wort) === 1 => 'bereich',
                ! $wortfolge && (str_contains($wort, '*') || str_contains($wort, '?')) => 'muster',
                default => 'enthaelt',
            };
        }
        // Bereich: Rohwert behalten; als Text gesucht zählt er wie „enthält“
        $wert = $art === 'bereich' ? Suchmuster::form(ltrim($wort, '<>=')) : Suchmuster::form($wort);

        return new self($art, $wert, $negiert, $wort, $wortfolge);
    }

    /** LIKE-Muster über den ganzen Wert: * = beliebig viele, ? = ein Zeichen */
    public function likeMuster(): string
    {
        return strtr(addcslashes($this->wert, '%_\\'), ['*' => '%', '?' => '_']);
    }

    public function regex(): string
    {
        return '/(?:^|\s)'.strtr(preg_quote($this->wert, '/'), ['\\*' => '.*', '\\?' => '.']).'(?:$|\s)/us';
    }

    /**
     * Grenzen eines Bereichs: [ab einschließlich, bis einschließlich, größer als, kleiner als], als Zahl oder ISO-Datum.
     * Ein Jahr allein meint das ganze Jahr. Null, wenn sich die Eingabe nicht lesen lässt.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string, 3: ?string}|null
     */
    public function bereich(string $typ): ?array
    {
        $lesen = fn (string $w, bool $ende): ?string => $typ === 'zahl' ? self::zahl($w) : self::datum($w, $ende);
        if (preg_match('/^(>=|<=|>|<)(.+)$/u', $this->roh, $t) === 1) {
            $wert = $lesen(trim($t[2]), in_array($t[1], ['<=', '>'], true));
            if ($wert === null) {
                return null;
            }

            return match ($t[1]) {
                '>=' => [$wert, null, null, null],
                '<=' => [null, $wert, null, null],
                '>' => [null, null, $wert, null],
                default => [null, null, null, $wert],
            };
        }
        if (str_contains($this->roh, '..')) {
            [$von, $bis] = array_map('trim', explode('..', $this->roh, 2));
            $a = $von === '' ? null : $lesen($von, false);
            $e = $bis === '' ? null : $lesen($bis, true);
            if (($von !== '' && $a === null) || ($bis !== '' && $e === null)) {
                return null;
            }

            return [$a, $e, null, null];
        }

        return null;
    }

    /** Bereich in PHP (Listen aus Zeilen): Zahl, sonst Datum, sonst wie „enthält“ */
    public function bereichPasst(string $wert): bool
    {
        foreach (['zahl', 'datum'] as $typ) {
            $grenzen = $this->bereich($typ);
            $ist = $typ === 'zahl' ? self::zahl($wert) : self::datum($wert, false);
            if ($grenzen === null || $ist === null) {
                continue;
            }
            $vergleich = fn (string $a, string $b): int => $typ === 'zahl' ? ((float) $a <=> (float) $b) : strcmp($a, $b);

            return ($grenzen[0] === null || $vergleich($ist, $grenzen[0]) >= 0)
                && ($grenzen[1] === null || $vergleich($ist, $grenzen[1]) <= 0)
                && ($grenzen[2] === null || $vergleich($ist, $grenzen[2]) > 0)
                && ($grenzen[3] === null || $vergleich($ist, $grenzen[3]) < 0);
        }

        return str_contains(Suchmuster::form($wert), $this->wert);
    }

    /** „1.234,56“, „1234.56“, „100 €“ → „1234.56“ */
    private static function zahl(string $w): ?string
    {
        $w = trim(str_replace(['€', ' ', "\u{a0}"], '', $w));
        if (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $w) === 1 || str_contains($w, ',')) {
            $w = str_replace(['.', ','], ['', '.'], $w);
        }

        return is_numeric($w) ? $w : null;
    }

    /** „31.3.2026“, „2026-03-31“, „3.2026“ (Monat), „2026“ (Jahr); $ende = letzter Tag eines Monats/Jahres */
    private static function datum(string $w, bool $ende): ?string
    {
        $w = trim($w);
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(\d{2}|\d{4})$/', $w, $t) === 1) {
            $jahr = strlen($t[3]) === 2 ? 2000 + (int) $t[3] : (int) $t[3];

            return checkdate((int) $t[2], (int) $t[1], $jahr) ? sprintf('%04d-%02d-%02d', $jahr, $t[2], $t[1]) : null;
        }
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $w, $t) === 1) {
            return checkdate((int) $t[2], (int) $t[3], (int) $t[1]) ? $w : null;
        }
        if (preg_match('/^(\d{1,2})\.(\d{4})$/', $w, $t) === 1 && (int) $t[1] >= 1 && (int) $t[1] <= 12) {
            $erster = sprintf('%04d-%02d-01', $t[2], $t[1]);

            return $ende ? date('Y-m-t', (int) strtotime($erster)) : $erster;
        }
        if (preg_match('/^\d{4}$/', $w) === 1) {
            return $ende ? $w.'-12-31' : $w.'-01-01';
        }

        return null;
    }
}

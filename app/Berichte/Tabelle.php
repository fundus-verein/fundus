<?php

declare(strict_types=1);

namespace App\Berichte;

/**
 * Eine Tabelle in einem Bericht (Fachkonzept 16). Die Zellen enthalten Rohwerte (Beträge als Dezimalzahl mit Punkt,
 * Anzahlen als int), damit dieselbe Tabelle auf dem Bildschirm, im PDF und in XLSX/ODS erscheinen kann: Für den
 * Bildschirm und das PDF formatiert {@see self::anzeigen()}, die Tabellenkalkulation bekommt echte Zahlen zum
 * Nachrechnen (10.14: „XLSX/ODS zum Nachrechnen“).
 */
final readonly class Tabelle
{
    /** Spaltenarten: wie eine Zelle angezeigt und in XLSX/ODS geschrieben wird */
    public const string TEXT = 'text';

    public const string EURO = 'euro';

    public const string ANZAHL = 'anzahl';

    public const string PROZENT = 'prozent';

    /** Zahl mit einer Nachkommastelle ohne Einheit, z. B. Megabyte in der Systemstatistik */
    public const string DEZIMAL = 'dezimal';

    /** @var list<list<string|int|float|null>> */
    public array $zeilen;

    /**
     * @param  string  $titel  Überschrift des Abschnitts
     * @param  list<array{0: string, 1: string}>  $spalten  je Spalte [Überschrift, Art]
     * @param  array<int, array<int, string|int|float|null>>  $zeilen  Schlüssel werden verworfen (Zeilen und Spalten der Reihe nach)
     * @param  list<int>  $summenzeilen  Indizes der Zeilen, die fett gesetzt werden (Summen, Ergebnisse)
     * @param  string|null  $hinweis  Satz unter der Tabelle, z. B. wie gerechnet wurde
     * @param  array<int, string>  $zeilenarten  Art je Zeile für alle Spalten außer der ersten, wenn eine Tabelle
     *                                           Jahre als Spalten und Kennzahlen verschiedener Art als Zeilen hat
     * @param  array<int, array<int, array<string, mixed>>>  $verweise  je Zeile und Spalte, worauf die Zelle verweist
     *                                                                  (Prüfpfad, 10.14): nur auf dem Bildschirm ein Link,
     *                                                                  siehe Querverweise::ausBericht()
     */
    public function __construct(
        public string $titel,
        public array $spalten,
        array $zeilen,
        public array $summenzeilen = [],
        public ?string $hinweis = null,
        public array $zeilenarten = [],
        public array $verweise = [],
    ) {
        $this->zeilen = array_values(array_map(array_values(...), $zeilen));
    }

    /** Art einer Zelle: die der Zeile, wenn eine angegeben ist (außer in der ersten Spalte), sonst die der Spalte. */
    public function art(int $zeile, int $spalte): string
    {
        if ($spalte > 0 && isset($this->zeilenarten[$zeile])) {
            return $this->zeilenarten[$zeile];
        }

        return $this->spalten[$spalte][1] ?? self::TEXT;
    }

    /** Zelle zur Anzeige (Bildschirm, PDF): Beträge „1.234,56 €“, Prozent „12,5 %“, leer „–“. */
    public function anzeigen(int $zeile, int $spalte): string
    {
        $wert = $this->zeilen[$zeile][$spalte] ?? null;
        if ($wert === null || $wert === '') {
            return '–';
        }

        return match ($this->art($zeile, $spalte)) {
            self::EURO => number_format((float) $wert, 2, ',', '.').' €',
            self::ANZAHL => number_format((float) $wert, 0, ',', '.'),
            self::PROZENT => number_format((float) $wert, 1, ',', '.').' %',
            self::DEZIMAL => number_format((float) $wert, 1, ',', '.'),
            default => (string) $wert,
        };
    }

    /** Rechtsbündig sind alle Zahlenspalten. */
    public function rechts(int $spalte): bool
    {
        return $spalte > 0 && (($this->spalten[$spalte][1] ?? self::TEXT) !== self::TEXT || $this->zeilenarten !== []);
    }

    public function leer(): bool
    {
        return $this->zeilen === [];
    }
}

<?php

declare(strict_types=1);

namespace App\Berichte;

/**
 * Ein fertig gerechneter Bericht: Titel, Zeitraum, Hinweise und Tabellen. Rechnen und Ausgeben sind getrennt
 * ({@see Berichtsausgabe}), damit Bildschirm, PDF und XLSX/ODS immer dieselben Zahlen zeigen.
 */
final readonly class Bericht
{
    /**
     * @param  string  $art  für das Exportprotokoll: statistik, steuer, kassenpruefung, jahresbericht
     * @param  string  $zeitraum  z. B. „2027“ oder „2025–2027“
     * @param  list<Tabelle>  $tabellen
     * @param  list<string>  $hinweise  Warnungen und Erläuterungen über den Tabellen (z. B. „vorläufig“)
     * @param  bool  $liste  Export einer Liste: Spaltenbreiten nach Inhalt, bei Bedarf Querformat
     * @param  list<Diagramm>  $diagramme  über den Tabellen, auf dem Bildschirm und im PDF (nicht in XLSX/ODS)
     */
    public function __construct(
        public string $art,
        public string $titel,
        public string $zeitraum,
        public array $tabellen,
        public array $hinweise = [],
        public array $diagramme = [],
        public bool $liste = false,
    ) {}

    /** Dateiname ohne Endung, z. B. „steuer-2025-2027“ */
    public function dateiname(): string
    {
        return $this->art.'-'.trim((string) preg_replace('/[^0-9A-Za-z]+/', '-', $this->zeitraum), '-');
    }
}

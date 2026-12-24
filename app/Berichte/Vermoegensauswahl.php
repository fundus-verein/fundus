<?php

declare(strict_types=1);

namespace App\Berichte;

/**
 * Was die Vermögensstatistik zeigt (Fachkonzept 16, 24.11.2026): Zeitraum und Filter aus dem Reiter
 * Berichte › Vermögen. Leere Listen schränken nicht ein.
 */
final readonly class Vermoegensauswahl
{
    public const string NACH_KATEGORIE = 'kategorie';

    public const string NACH_PROJEKT = 'projekt';

    /**
     * @param  string  $von  erster Tag (Datum)
     * @param  string  $bis  letzter Tag (Datum, einschließlich)
     * @param  list<string>  $sphaeren
     * @param  list<int>  $projekte  0 = ohne Projekt
     * @param  list<int>  $geldkonten
     * @param  string  $gliederung  NACH_KATEGORIE oder NACH_PROJEKT: wie Herkunft und Verwendung aufgeteilt werden
     * @param  float  $sonstigeAb  Anteil in Prozent: kleinere Posten einer Seite stehen zusammen unter „Sonstige“
     */
    public function __construct(
        public string $von,
        public string $bis,
        public array $sphaeren = [],
        public array $projekte = [],
        public array $geldkonten = [],
        public string $gliederung = self::NACH_KATEGORIE,
        public bool $nurFestgeschrieben = false,
        public float $sonstigeAb = 2.0,
    ) {
        if ($von > $bis) {
            throw new \DomainException('Der Zeitraum beginnt nach seinem Ende.');
        }
    }

    /** Mit Bestand (Anfangs- und Endbestand im Diagramm) nur ohne Filter auf Sphäre und Projekt: ein Projekt hat kein Konto */
    public function mitBestand(): bool
    {
        return $this->sphaeren === [] && $this->projekte === [];
    }
}

<?php

declare(strict_types=1);

namespace App\Kassenbuch\Tabellenformat;

/**
 * Alles, was in eine Kassenbuch-Tabelle geschrieben wird, als einfache Daten.
 * Erzeugt von KassenbuchdatenLaden, geschrieben von KassenbuchTabelle. Durch die Trennung
 * lässt sich die Tabelle ohne Datenbank testen, und Export und Vorlage teilen denselben Schreiber.
 */
final readonly class Kassenbuchdaten
{
    /**
     * @param  list<array{bezeichnung: string, kontoart: string, anfangsbestand: ?string}>  $geldkonten
     * @param  list<array{bezeichnung: string, richtung: string, vorschlag: string, ab: string, bis: ?string}>  $kategorien
     * @param  list<array{bezeichnung: string, steuerlich: bool}>  $sphaeren
     * @param  list<array{bezeichnung: string, anteile: string, ab: string, bis: ?string}>  $aufteilungsschluessel
     * @param  list<array<string, string|null>>  $buchungen  Zeilen mit den Spalten aus Tabellenformat::SPALTEN (bei der Vorlage leer)
     */
    public function __construct(
        public string $verein,
        public string $geschaeftsjahr,
        public string $beginn,
        public string $ende,
        public string $belegnummerFormat,
        public string $naechsteBelegnummer,
        public \DateTimeImmutable $erzeugtAm,
        public array $geldkonten,
        public array $kategorien,
        public array $sphaeren,
        public array $aufteilungsschluessel,
        public array $buchungen = [],
    ) {}

    public function istVorlage(): bool
    {
        return $this->buchungen === [];
    }
}

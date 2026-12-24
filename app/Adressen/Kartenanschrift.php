<?php

declare(strict_types=1);

namespace App\Adressen;

/**
 * Eine Anschrift, wie sie im Adressverzeichnis steht (Fachkonzept 18.7, E-55): amtliche Schreibweise von
 * Straße, Postleitzahl und Ort. Die Hausnummer kann fehlen, weil OpenStreetMap nicht jedes Haus
 * kennt; dann bleibt die eingegebene Hausnummer stehen.
 */
final readonly class Kartenanschrift
{
    public function __construct(
        public ?string $strasse,
        public ?string $hausnummer,
        public ?string $plz,
        public ?string $ort,
        public ?string $ortsteil,
        public string $land,
    ) {}

    /** Für Vorschlagslisten: „Hauptstraße 5, 68159 Mannheim (Innenstadt)“ */
    public function text(): string
    {
        $strasse = trim(($this->strasse ?? '').' '.($this->hausnummer ?? ''));
        $ort = trim(($this->plz ?? '').' '.($this->ort ?? ''));
        $zusatz = $this->ortsteil !== null && $this->ortsteil !== $this->ort ? " ({$this->ortsteil})" : '';

        return implode(', ', array_filter([$strasse, $ort], fn (string $s): bool => $s !== '')).$zusatz;
    }

    /**
     * Felder in der Form des Partnerformulars (Spalten von anschrift_zustand).
     * Die Hausnummer nur, wenn das Verzeichnis sie kennt.
     *
     * @return array<string, string>
     */
    public function felder(): array
    {
        return array_filter([
            'strasse' => $this->strasse,
            'hausnummer' => $this->hausnummer,
            'plz' => $this->plz,
            'ort' => $this->ort,
            'land' => $this->land,
        ], fn (?string $wert): bool => $wert !== null);
    }
}

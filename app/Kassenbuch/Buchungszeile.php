<?php

declare(strict_types=1);

namespace App\Kassenbuch;

/**
 * Eine Zeile einer Buchung, bevor sie gespeichert wird (Fachkonzept 10.3): Betrag mit Vorzeichen,
 * Kategorie und Sphäre. Sphäre und Aufteilungsschlüssel sind eine Momentaufnahme (G6).
 * Das Projekt ist eine zusätzliche Auswertungsdimension, unabhängig von der Sphäre (10.11).
 */
final readonly class Buchungszeile
{
    /** Betrag als Dezimaltext mit zwei Nachkommastellen, z. B. "-20.00" */
    public string $betrag;

    public function __construct(
        string $betrag,
        public int $kategorie,
        public Sphaere $sphaere,
        public ?int $aufteilungsschluessel = null,
        public ?int $partner = null,
        public ?string $text = null,
        public ?int $projekt = null,
    ) {
        $this->betrag = Betrag::pruefen($betrag);
        if (Betrag::cent($this->betrag) === 0) {
            throw new \InvalidArgumentException('Eine Buchungszeile über 0,00 € hat keinen Sinn.');
        }
        if ($sphaere === Sphaere::Neutral) {
            throw new \InvalidArgumentException('„Neutral“ gibt es nur für Geldtransfers, und die haben keine Zeilen.');
        }
    }

    /** @return array<string, string|int|null> Spalten der Tabelle buchung_zeile */
    public function alsZeile(int $buchungId): array
    {
        return [
            'buchung_id' => $buchungId,
            'betrag' => $this->betrag,
            'buchungskategorie_id' => $this->kategorie,
            'sphaere' => $this->sphaere->value,
            'aufteilungsschluessel_id' => $this->aufteilungsschluessel,
            'partner_id' => $this->partner,
            'text' => $this->text === null || trim($this->text) === '' ? null : trim($this->text),
            'projekt_id' => $this->projekt,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Kassenbuch;

use App\Support\Gueltigkeit\AnkerMitZustand;
use App\Support\Gueltigkeit\Folgezustaende;

/**
 * Buchungskategorien (Fachkonzept 5.4.11, 10.5). Jede Kategorie schlägt beim Buchen entweder
 * eine Standard-Sphäre oder einen Standard-Aufteilungsschlüssel vor (die Datenbank verlangt
 * genau eins von beiden). Welche Kategorien es gibt, entscheidet der Verein, nicht der Code.
 */
final class Buchungskategorien extends AnkerMitZustand
{
    protected function anker(): string
    {
        return 'buchungskategorie';
    }

    protected function zustandsspalten(): array
    {
        return ['bezeichnung', 'richtung', 'standard_sphaere', 'standard_aufteilungsschluessel_id'];
    }

    protected function bezeichnung(): string
    {
        return 'Buchungskategorie';
    }

    /** Kategorie mit einer Standard-Sphäre, z. B. "Zinserträge" → Vermögensverwaltung. */
    public function mitSphaere(string $ab, string $bezeichnung, Richtung $richtung, Sphaere $sphaere): int
    {
        return $this->neu([], $ab, [
            'bezeichnung' => $bezeichnung,
            'richtung' => $richtung->value,
            'standard_sphaere' => $sphaere->value,
            'standard_aufteilungsschluessel_id' => null,
        ]);
    }

    /** Kategorie mit einem Standard-Aufteilungsschlüssel, z. B. "Standgebühr" → Schlüssel "Fest". */
    public function mitSchluessel(string $ab, string $bezeichnung, Richtung $richtung, int $aufteilungsschluesselId): int
    {
        return $this->neu([], $ab, [
            'bezeichnung' => $bezeichnung,
            'richtung' => $richtung->value,
            'standard_sphaere' => null,
            'standard_aufteilungsschluessel_id' => $aufteilungsschluesselId,
        ]);
    }

    /** Ab einem Datum eine andere Standard-Sphäre vorschlagen (ersetzt einen Schlüssel). */
    public function sphaereAendern(int $id, string $ab, Sphaere $sphaere, ?Folgezustaende $folge = null, ?string $kommentar = null): void
    {
        $this->fortschreiben($id, $ab, ['standard_sphaere' => $sphaere->value, 'standard_aufteilungsschluessel_id' => null], $folge, $kommentar);
    }
}

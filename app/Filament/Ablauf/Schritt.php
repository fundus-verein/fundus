<?php

declare(strict_types=1);

namespace App\Filament\Ablauf;

/**
 * Ein Schritt eines Ablaufs: Name, Zustand und auf Wunsch ein kurzes Ergebnis („(3 offen)“,
 * „ausgeführt“) und ein Link auf die Stelle, an der man ihn erledigt.
 *
 * $ton färbt das Ergebnis: 'gefahr' (rot) oder 'erfolg' (grün); null lässt es in der Schriftfarbe.
 */
final readonly class Schritt
{
    public function __construct(
        public string $bezeichnung,
        public Schrittzustand $zustand = Schrittzustand::Offen,
        public ?string $zusatz = null,
        public ?string $ton = null,
        public ?string $url = null,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

/** Status-Ereignisse einer Anmeldung (5.4.12); es gilt das letzte. */
enum Anmeldestatus: string
{
    case Angemeldet = 'angemeldet';
    case Warteliste = 'warteliste';
    case Abgemeldet = 'abgemeldet';
    case Teilgenommen = 'teilgenommen';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Angemeldet => 'angemeldet',
            self::Warteliste => 'Warteliste',
            self::Abgemeldet => 'abgemeldet',
            self::Teilgenommen => 'teilgenommen',
        };
    }

    public function farbe(): string
    {
        return match ($this) {
            self::Angemeldet => 'info',
            self::Warteliste => 'warning',
            self::Abgemeldet => 'gray',
            self::Teilgenommen => 'success',
        };
    }
}

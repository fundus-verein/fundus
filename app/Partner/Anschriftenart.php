<?php

declare(strict_types=1);

namespace App\Partner;

/** Fachkonzept 5.4.1: Ein Partner kann je Art eine Anschrift haben, jede mit eigener Geschichte. */
enum Anschriftenart: string
{
    case Wohnanschrift = 'wohnanschrift';
    case Postanschrift = 'postanschrift';
    case Rechnungsanschrift = 'rechnungsanschrift';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Wohnanschrift => 'Wohnanschrift',
            self::Postanschrift => 'Postanschrift',
            self::Rechnungsanschrift => 'Rechnungsanschrift',
        };
    }
}

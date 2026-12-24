<?php

declare(strict_types=1);

namespace App\Projekte;

/** Art eines Projekts (Fachkonzept 5.4.11); nur zum Ordnen und Filtern. */
enum Projektart: string
{
    case Veranstaltung = 'veranstaltung';
    case Spendenaktion = 'spendenaktion';
    case Foerderprojekt = 'foerderprojekt';
    case Anschaffung = 'anschaffung';
    case Sonstiges = 'sonstiges';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Veranstaltung => 'Veranstaltung',
            self::Spendenaktion => 'Spendenaktion',
            self::Foerderprojekt => 'Förderprojekt',
            self::Anschaffung => 'Anschaffung',
            self::Sonstiges => 'Sonstiges',
        };
    }

    /** @return array<string, string> */
    public static function auswahl(): array
    {
        return array_column(array_map(fn (self $a): array => [$a->value, $a->bezeichnung()], self::cases()), 1, 0);
    }
}

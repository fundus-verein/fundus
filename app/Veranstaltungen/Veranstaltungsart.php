<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

/** Art einer Veranstaltung (Fachkonzept 5.4.12); nur zum Ordnen und Filtern. */
enum Veranstaltungsart: string
{
    case Fest = 'fest';
    case Benefiz = 'benefiz';
    case Infoabend = 'infoabend';
    case Arbeitseinsatz = 'arbeitseinsatz';
    case Sonstiges = 'sonstiges';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Fest => 'Fest',
            self::Benefiz => 'Benefiz',
            self::Infoabend => 'Info-Abend',
            self::Arbeitseinsatz => 'Arbeitseinsatz',
            self::Sonstiges => 'Sonstiges',
        };
    }

    /** @return array<string, string> */
    public static function auswahl(): array
    {
        return array_column(array_map(fn (self $a): array => [$a->value, $a->bezeichnung()], self::cases()), 1, 0);
    }
}

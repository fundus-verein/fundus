<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

/**
 * An wen sich eine Veranstaltung richtet (14.2). Bei „Gruppe“ (z. B. Helferpool) nennt die
 * Veranstaltung die Gruppe (veranstaltung.gruppe_id).
 */
enum Zielgruppe: string
{
    case Oeffentlich = 'oeffentlich';
    case Mitglieder = 'mitglieder';
    case Gruppe = 'gruppe';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Oeffentlich => 'öffentlich',
            self::Mitglieder => 'Mitglieder',
            self::Gruppe => 'eine Gruppe',
        };
    }

    /** @return array<string, string> */
    public static function auswahl(): array
    {
        return [self::Oeffentlich->value => 'öffentlich', self::Mitglieder->value => 'Mitglieder', self::Gruppe->value => 'eine Gruppe'];
    }
}

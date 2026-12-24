<?php

declare(strict_types=1);

namespace App\Vorstand;

/** Art eines Gremiums (Fachkonzept 5.4.6, 12.1). Spiegelt den CHECK an gremium.art. */
enum Gremienart: string
{
    case Vorstand = 'vorstand';
    case Mitgliederversammlung = 'mitgliederversammlung';
    case Kassenpruefung = 'kassenpruefung';
    case Beirat = 'beirat';
    case Arbeitskreis = 'arbeitskreis';
    case Sonstiges = 'sonstiges';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Vorstand => 'Vorstand',
            self::Mitgliederversammlung => 'Mitgliederversammlung',
            self::Kassenpruefung => 'Kassenprüfung',
            self::Beirat => 'Beirat',
            self::Arbeitskreis => 'Arbeitskreis',
            self::Sonstiges => 'Sonstiges',
        };
    }

    /** @return array<string, string> */
    public static function auswahl(): array
    {
        $auswahl = [];
        foreach (self::cases() as $art) {
            $auswahl[$art->value] = $art->bezeichnung();
        }

        return $auswahl;
    }
}

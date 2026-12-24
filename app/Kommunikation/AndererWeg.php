<?php

declare(strict_types=1);

namespace App\Kommunikation;

/**
 * Wie eine Nachricht hinausging, wenn nicht über Fundus (23.11.2026): für die Vermerke „anders erledigt“
 * an Kündigungsbestätigung und Vorabankündigung. Feste Auswahl statt Freitext, damit die Vermerke keine
 * Personendaten enthalten; was dazu zu sagen ist, steht als Kommentar im Änderungsprotokoll.
 */
enum AndererWeg: string
{
    case Persoenlich = 'persoenlich';
    case Telefon = 'telefon';
    case Email = 'email';
    case Brief = 'brief';
    case Altsystem = 'altsystem';
    case Sonstiges = 'sonstiges';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Persoenlich => 'persönlich',
            self::Telefon => 'telefonisch',
            self::Email => 'eigene E-Mail (nicht über Fundus)',
            self::Brief => 'Brief (nicht über Fundus)',
            self::Altsystem => 'schon im Altsystem',
            self::Sonstiges => 'auf anderem Weg',
        };
    }

    /** @return array<string, string> für Auswahlfelder */
    public static function auswahl(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $w): array => [$w->value => $w->bezeichnung()])->all();
    }
}

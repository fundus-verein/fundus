<?php

declare(strict_types=1);

namespace App\Ruecklagen;

/** Art einer Rücklage nach § 62 Abs. 1 AO (Fachkonzept 10.9). Bestimmt, nach welcher Vorschrift die Mittel gebunden sind. */
enum Ruecklagenart: string
{
    /** Nr. 1: für ein konkretes, beschlossenes Vorhaben (Projektrücklage) */
    case Zweck = 'zweck';

    /** Nr. 2: für die Wiederbeschaffung von Wirtschaftsgütern, die der Verein für seine Zwecke braucht */
    case Wiederbeschaffung = 'wiederbeschaffung';

    /** Nr. 3: ohne Zweck, der Höhe nach begrenzt (Höchstbetrag, siehe Ruecklagen::hoechstbetragFrei) */
    case Frei = 'frei';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Zweck => 'Zweckrücklage',
            self::Wiederbeschaffung => 'Wiederbeschaffungsrücklage',
            self::Frei => 'Freie Rücklage',
        };
    }

    /** @return array<string, string> */
    public static function auswahl(): array
    {
        return array_column(array_map(fn (self $a): array => [$a->value, $a->bezeichnung()], self::cases()), 1, 0);
    }
}

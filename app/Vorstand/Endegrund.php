<?php

declare(strict_types=1);

namespace App\Vorstand;

/** Warum eine Amtsführung endet (amt_besetzung.ende_grund). */
enum Endegrund: string
{
    case Amtszeit = 'amtszeit';
    case Nachfolge = 'nachfolge';
    case Ruecktritt = 'ruecktritt';
    case Abberufung = 'abberufung';
    case Tod = 'tod';
    case Sonstiges = 'sonstiges';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Amtszeit => 'Ende der Amtszeit',
            self::Nachfolge => 'Nachfolge im Amt',
            self::Ruecktritt => 'Rücktritt',
            self::Abberufung => 'Abberufung',
            self::Tod => 'Tod',
            self::Sonstiges => 'Sonstiges',
        };
    }

    /**
     * Die Gründe, die man von Hand wählt. „Nachfolge“ setzt Fundus selbst, wenn die Neuwahl eine
     * Amtsfortführung beendet; „Ende der Amtszeit“ ergibt sich aus der Wahl.
     *
     * @return array<string, string>
     */
    public static function vonHand(): array
    {
        $auswahl = [];
        foreach ([self::Ruecktritt, self::Abberufung, self::Tod, self::Amtszeit, self::Sonstiges] as $grund) {
            $auswahl[$grund->value] = $grund->bezeichnung();
        }

        return $auswahl;
    }
}

<?php

declare(strict_types=1);

namespace App\Mitglieder;

/** Warum eine Mitgliedschaft endet (Fachkonzept 5.4.2, 6.2). */
enum Beendigungsgrund: string
{
    case Kuendigung = 'kuendigung';
    case Ausschluss = 'ausschluss';
    case Tod = 'tod';
    case Streichung = 'streichung';
    /** Nur aus der Übernahme: im Altsystem steht ein Austritt, aber kein Grund (6.5). */
    case Unbekannt = 'unbekannt';
    /** Doppelt geführte Person zusammengeführt: kein Austritt, die Person bleibt mit der anderen Mitgliedschaft Mitglied (6.4). */
    case Zusammenfuehrung = 'zusammenfuehrung';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Kuendigung => 'Kündigung',
            self::Ausschluss => 'Ausschluss',
            self::Tod => 'Tod',
            self::Streichung => 'Streichung',
            self::Unbekannt => 'unbekannt (Übernahme)',
            self::Zusammenfuehrung => 'Zusammenführung',
        };
    }
}

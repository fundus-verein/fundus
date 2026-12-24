<?php

declare(strict_types=1);

namespace App\Kassenbuch;

/**
 * Die steuerlichen Sphären (Fachkonzept 10.5). Gesetzlich vorgegeben, darum fest im Code und in
 * der Tabelle sphaere (die Anwendung darf sie nur lesen). Die Bezeichnungen für die Oberfläche
 * kommen aus der Tabelle.
 */
enum Sphaere: string
{
    case Ideell = 'ideell';
    case Vermoegensverwaltung = 'vermoegensverwaltung';
    case Zweckbetrieb = 'zweckbetrieb';
    case Wirtschaftlich = 'wirtschaftlich';
    /** nur für Geldtransfers zwischen eigenen Konten */
    case Neutral = 'neutral';
    /** fremdes Geld, das nur durch die Kasse läuft */
    case Durchlaufend = 'durchlaufend';

    /** Geht in die Sphärenauswertung ein und darf in Aufteilungsschlüsseln vorkommen. */
    public function steuerlich(): bool
    {
        return ! in_array($this, [self::Neutral, self::Durchlaufend], true);
    }
}

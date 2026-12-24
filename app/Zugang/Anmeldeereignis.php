<?php

declare(strict_types=1);

namespace App\Zugang;

/** Ereignisse im Anmeldeprotokoll (Spalte anmeldeprotokoll.ereignis). */
enum Anmeldeereignis: string
{
    case Anmeldung = 'anmeldung';
    case Fehlversuch = 'fehlversuch';
    case ZweiterFaktorFalsch = 'zweiter_faktor_falsch';
    case Gesperrt = 'gesperrt';                      // zu viele Versuche, vorübergehend gesperrt
    case Abmeldung = 'abmeldung';
    case Zeitablauf = 'zeitablauf';                  // automatische Abmeldung nach Inaktivität
    case KennwortZurueckgesetzt = 'kennwort_zurueckgesetzt';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Anmeldung => 'Anmeldung',
            self::Fehlversuch => 'Fehlversuch',
            self::ZweiterFaktorFalsch => 'Zweiter Faktor falsch',
            self::Gesperrt => 'Vorübergehend gesperrt',
            self::Abmeldung => 'Abmeldung',
            self::Zeitablauf => 'Abmeldung nach Inaktivität',
            self::KennwortZurueckgesetzt => 'Kennwort zurückgesetzt',
        };
    }
}

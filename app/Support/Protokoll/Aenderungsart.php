<?php

declare(strict_types=1);

namespace App\Support\Protokoll;

/** Art einer Änderung im Änderungsprotokoll (Fachkonzept G10, 5.3). */
enum Aenderungsart: string
{
    case Ersterfassung = 'Ersterfassung';
    case Fortschreibung = 'Fortschreibung';
    case Korrektur = 'Korrektur';
    case Beendigung = 'Beendigung';
    case Import = 'Import';
    case Nacherfassung = 'Nacherfassung';          // Übergangszeit 2027 (Fachkonzept 10.8)
    case Zusammenfuehrung = 'Zusammenführung';
    case Anonymisierung = 'Anonymisierung';        // DSGVO (17.4)
    case Softwareupdate = 'Softwareupdate';        // z. B. Abgleich des Parameterkatalogs

    /** Bei Korrekturen und Anonymisierungen muss begründet werden, warum. */
    public function kommentarPflicht(): bool
    {
        return in_array($this, [self::Korrektur, self::Anonymisierung], true);
    }
}

<?php

declare(strict_types=1);

namespace App\Filament\Ablauf;

/**
 * Zustand eines Schritts in der Schrittleiste (Baukasten „Ablauf“, 24.11.2026).
 */
enum Schrittzustand: string
{
    /** Schon getan: grün mit Haken */
    case Erledigt = 'erledigt';

    /** Hier steht der Vorgang gerade: hervorgehoben */
    case Aktuell = 'aktuell';

    /** Kommt noch: blass */
    case Offen = 'offen';

    /** Fällt weg, weil der Vorgang anders geendet hat (verworfen, abgelehnt): durchgestrichen */
    case Entfaellt = 'entfaellt';
}

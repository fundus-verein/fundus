<?php

declare(strict_types=1);

namespace App\Support\Protokoll;

/** Woher eine Änderung kommt (Fachkonzept G10). */
enum Quelle: string
{
    case Verwaltung = 'Verwaltung';
    case Portal = 'Portal';
    case Formular = 'Formular';
    case Import = 'Import';
    case Konsole = 'Konsole';
    case System = 'System';
    // eine fremde Anwendung mit eigenem Token, z. B. die Förderideen-Plattform (13.3)
    case Schnittstelle = 'Schnittstelle';
}

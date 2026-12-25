<?php

declare(strict_types=1);

namespace App\Dokumente;

/** Wie ein Dokument zum Verein kam (Fachkonzept 5.4.13, 11.6). */
enum Eingangsweg: string
{
    case Upload = 'Upload';
    case Scan = 'Scan';
    case EMail = 'E-Mail';
    case Portal = 'Portal';
    case System = 'System';   // vom System erzeugt, z. B. Lastschriftprotokoll
    case Importordner = 'Import-Ordner';   // aus dem Import-Ordner der externen Ablage abgeholt (18.5)
    case Schnittstelle = 'Schnittstelle';   // von einer fremden Anwendung mit Token geschickt (13.3)
}

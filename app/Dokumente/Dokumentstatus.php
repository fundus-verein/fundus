<?php

declare(strict_types=1);

namespace App\Dokumente;

/**
 * Status eines Dokuments (Fachkonzept 11.7). „In Bearbeitung“ und „erledigt“ setzen später die
 * Vorgänge (11.8): Erledigt ist ein Dokument erst, wenn alle Vorgänge daraus abgeschlossen sind.
 */
enum Dokumentstatus: string
{
    case Neu = 'neu';
    case Klassifiziert = 'klassifiziert';
    case InBearbeitung = 'in Bearbeitung';
    case Erledigt = 'erledigt';
}

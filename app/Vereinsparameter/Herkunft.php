<?php

declare(strict_types=1);

namespace App\Vereinsparameter;

/** Woher ein Parameterwert stammt (Fachkonzept 5.12, Parameterwert „Herkunft“). */
enum Herkunft: string
{
    case VorgabeUebernommen = 'Vorgabe übernommen';
    case Bestaetigt = 'vom Verein bestätigt';
    case Festgelegt = 'vom Verein festgelegt';
}

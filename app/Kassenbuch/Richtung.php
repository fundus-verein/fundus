<?php

declare(strict_types=1);

namespace App\Kassenbuch;

/** Wofür eine Buchungskategorie gedacht ist (Fachkonzept 5.4.11). */
enum Richtung: string
{
    case Einnahme = 'Einnahme';
    case Ausgabe = 'Ausgabe';
    case Beides = 'beides';
}

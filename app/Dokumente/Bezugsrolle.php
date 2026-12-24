<?php

declare(strict_types=1);

namespace App\Dokumente;

/** Wie ein Dokument zu einem Objekt steht (Fachkonzept 5.4.13, Dokumentbezug). */
enum Bezugsrolle: string
{
    case Betrifft = 'betrifft';
    case AnlageZu = 'Anlage zu';
    case NachweisFuer = 'Nachweis für';
}

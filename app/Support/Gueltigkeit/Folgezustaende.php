<?php

declare(strict_types=1);

namespace App\Support\Gueltigkeit;

/**
 * Was mit Zuständen passiert, die NACH dem Stichtag einer Fortschreibung schon beginnen
 * (Fachkonzept 5.3, Grundoperation 1 „Fortschreiben ab Datum D“).
 *
 * Beispiel: Ab 01.01.2028 ist schon ein neuer Mindestbeitrag eingetragen. Jetzt wird
 * rückwirkend ab 01.07.2027 ein anderer Wert erfasst. Gilt der neue Wert nur bis
 * 31.12.2027 (Erhalten) oder ersetzt er auch den Eintrag ab 2028 (Ersetzen)?
 */
enum Folgezustaende
{
    /** Folgezustände bleiben; der neue Zustand endet, wo der nächste beginnt. */
    case Erhalten;

    /** Folgezustände werden gelöscht; der neue Zustand gilt offen. */
    case Ersetzen;
}

<?php

declare(strict_types=1);

namespace App\Kassenbuch;

/**
 * Art einer Buchung (Fachkonzept 5.4.11, 10.3). Die Werte entsprechen der CHECK-Bedingung der
 * Tabelle buchung; was jede Art verlangt, prüft die Datenbank beim COMMIT (pruefe_buchung).
 */
enum Buchungsart: string
{
    /** Geld kommt herein oder geht hinaus: Zeilen mit Kategorie und Sphäre */
    case EinnahmeAusgabe = 'Einnahme/Ausgabe';
    /** zwischen eigenen Konten, Summe 0, ohne Zeilen (keine Einnahme, keine Ausgabe) */
    case Geldtransfer = 'Geldtransfer';
    /** ohne Geldfluss, z. B. Aufwands- oder Sachspende (9.1): Zeilen mit Summe 0 */
    case Verrechnung = 'Verrechnung';
    /** hebt eine festgeschriebene Buchung auf: ihre Zeilen mit umgekehrtem Vorzeichen (10.8) */
    case Storno = 'Storno';
}

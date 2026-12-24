<?php

declare(strict_types=1);

namespace App\Zugang;

/**
 * Die Verwaltungsrollen (Fachkonzept 4.1). Spiegelt die Tabelle `rolle`; ein Test prüft, dass beide
 * übereinstimmen. Bezeichnung, Beschreibung und Eigenschaften stehen in der Tabelle, nicht hier.
 *
 * Mitglied, Spender, Antragsteller und Helfer fehlen mit Absicht: Sie werden nicht vergeben,
 * sondern ergeben sich aus Mitgliedschaft, Spende, Antrag und Dienst.
 */
enum Rolle: string
{
    case Vorsitz = 'vorsitz';
    case StellvVorsitz = 'stellv_vorsitz';
    case Vorstand = 'vorstand';
    case Kasse = 'kasse';
    case Schriftfuehrung = 'schriftfuehrung';
    case Mitgliederverwaltung = 'mitgliederverwaltung';
    case Kassenpruefung = 'kassenpruefung';
    case Datenschutz = 'datenschutz';
    case Betriebspruefung = 'betriebspruefung';
    case Steuerberatung = 'steuerberatung';
    case Administrator = 'administrator';
    case Betreiber = 'betreiber';
}

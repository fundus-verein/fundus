<?php

declare(strict_types=1);

namespace App\Ruecklagen;

/** Art einer Rücklagenbewegung (Fachkonzept 10.9). Spiegelt die Prüfung ruecklage_bewegung.art. */
enum Bewegungsart: string
{
    /** Stand aus der Zeit vor Fundus (10.8), mit Verweis auf den ursprünglichen Beschluss oder einen Nachweis */
    case Eroeffnung = 'eroeffnung';
    case Bildung = 'bildung';

    /** Die Mittel wurden für den Zweck ausgegeben; die Ausgabe selbst steht im Kassenbuch */
    case AufloesungVerwendung = 'aufloesung_verwendung';

    /** Der Zweck ist entfallen; die Mittel sind wieder frei und müssen zeitnah verwendet werden */
    case AufloesungWegfall = 'aufloesung_wegfall';
    case Storno = 'storno';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Eroeffnung => 'Eröffnung',
            self::Bildung => 'Bildung',
            self::AufloesungVerwendung => 'Auflösung (Verwendung)',
            self::AufloesungWegfall => 'Auflösung (Zweck entfallen)',
            self::Storno => 'Storno',
        };
    }
}

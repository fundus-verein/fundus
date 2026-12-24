<?php

declare(strict_types=1);

namespace App\Partner;

/**
 * Natürliche Person, Organisation (Schule, Firma, Verein) oder Familie (Ehepaar, Familie mit freiem
 * Namen wie „Anna u. Ben Muster“). Unveränderlich (5.4.1).
 *
 * Die Familie führt ihren Namen wie eine Organisation (Namensgruppe Organisationsname), hat aber kein
 * Geburtsdatum und keine Rechtsform. Sie ist ein Mitglied mit einer Stimme (18.11.2026).
 */
enum Partnertyp: string
{
    case Person = 'person';
    case Organisation = 'organisation';
    case Familie = 'familie';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Person => 'Person',
            self::Organisation => 'Organisation',
            self::Familie => 'Familie',
        };
    }

    /** Die Merkmalsgruppe mit dem Namen, Pflicht über die ganze Existenz (I1). */
    public function namensgruppe(): Merkmalsgruppe
    {
        return match ($this) {
            self::Person => Merkmalsgruppe::Personenname,
            self::Organisation, self::Familie => Merkmalsgruppe::Organisationsname,
        };
    }

    /** Wie die Mitgliedsart „Für wen“ diesen Typ kennt: Familien zählen wie Personen (Natürliche, nicht Körperschaft). */
    public function artenSchluessel(): string
    {
        return $this === self::Organisation ? 'organisation' : 'person';
    }

    /**
     * Familienname für die Briefanrede: das letzte Wort des frei geführten Namens
     * („Anna u. Ben Muster“ → „Muster“, „Familie Muster“ → „Muster“).
     */
    public static function familiennachname(string $name): string
    {
        $worte = preg_split('/\s+/u', trim($name)) ?: [];

        return $worte === [] ? '' : (string) end($worte);
    }
}

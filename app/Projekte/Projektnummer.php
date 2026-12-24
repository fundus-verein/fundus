<?php

declare(strict_types=1);

namespace App\Projekte;

use App\Mitglieder\Mitgliedsnummer;
use App\Vereinsparameter\Vereinsparameter;

/**
 * Anzeige der Projektnummer nach dem Vereinsparameter projekt.nummer_format (10.11). Gespeichert
 * wird nur die Zahl, damit ein neues Format auch für alte Nummern gilt (wie bei der Mitgliedsnummer, 6.3).
 */
final class Projektnummer
{
    /** @var array<string, string> Format je Stichtag, für die Dauer einer Anfrage */
    private array $formate = [];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    public function anzeigen(int $nummer, ?string $stichtag = null): string
    {
        $tag = $stichtag ?? now()->toDateString();
        $this->formate[$tag] ??= (string) $this->parameter->wert('projekt.nummer_format', $tag);

        return Mitgliedsnummer::formatieren($this->formate[$tag], $nummer);
    }
}

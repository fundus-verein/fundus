<?php

declare(strict_types=1);

namespace App\Mitglieder;

use App\Vereinsparameter\Vereinsparameter;

/**
 * Anzeige der Mitgliedsnummer nach dem Vereinsparameter mitgliedschaft.nummer_format (6.3).
 * Gespeichert wird nur die Zahl, damit ein neues Format auch für alte Nummern gilt und
 * Verwendungszwecke auf Kontoauszügen weiter gefunden werden.
 */
final class Mitgliedsnummer
{
    /** @var array<string, string> Format je Stichtag, für die Dauer einer Anfrage */
    private array $formate = [];

    public function __construct(private readonly Vereinsparameter $parameter) {}

    public function anzeigen(int $nummer, ?string $stichtag = null): string
    {
        $tag = $stichtag ?? now()->toDateString();
        $this->formate[$tag] ??= (string) $this->parameter->wert('mitgliedschaft.nummer_format', $tag);

        return self::formatieren($this->formate[$tag], $nummer);
    }

    /** {nummer} = Zahl, {nummer:5} = Zahl mit 5 Stellen (führende Nullen). */
    public static function formatieren(string $format, int $nummer): string
    {
        return (string) preg_replace_callback(
            '/\{nummer(?::(\d))?\}/',
            fn (array $treffer): string => str_pad((string) $nummer, (int) ($treffer[1] ?? 0), '0', STR_PAD_LEFT),
            $format,
        );
    }
}

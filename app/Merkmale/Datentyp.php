<?php

declare(strict_types=1);

namespace App\Merkmale;

use App\Support\Anzeige;

/** Datentyp eines freien Merkmals (Fachkonzept 5.4.1, Merkmalsdefinition). Ändert sich nie. */
enum Datentyp: string
{
    case Text = 'text';
    case Zahl = 'zahl';
    case Datum = 'datum';
    case JaNein = 'janein';
    case Auswahl = 'auswahl';

    public function bezeichnung(): string
    {
        return match ($this) {
            self::Text => 'Text',
            self::Zahl => 'Zahl',
            self::Datum => 'Datum',
            self::JaNein => 'ja/nein',
            self::Auswahl => 'Auswahl',
        };
    }

    /** @return array<string, string> */
    public static function auswahl(): array
    {
        return array_column(array_map(fn (self $d): array => [$d->value, $d->bezeichnung()], self::cases()), 1, 0);
    }

    /**
     * Eingabe in die feste Schreibweise bringen, in der die Datenbank den Wert prüft und speichert
     * (Zahl mit Punkt, Datum JJJJ-MM-TT, „ja“/„nein“). Unpassendes ist ein fachlicher Fehler.
     *
     * @param  list<string>|null  $auswahlwerte
     */
    public function normalisieren(mixed $eingabe, ?array $auswahlwerte = null): string
    {
        $text = is_bool($eingabe) ? ($eingabe ? 'ja' : 'nein') : trim((string) $eingabe);
        if ($text === '') {
            throw new \DomainException('Bitte einen Wert angeben; zum Entfernen „Beenden ab …“.');
        }

        return match ($this) {
            self::Text => mb_substr($text, 0, 500),
            self::Zahl => preg_match('/^-?\d+([.,]\d+)?$/', $text) === 1
                ? str_replace(',', '.', $text) : throw new \DomainException("„{$text}“ ist keine Zahl."),
            self::Datum => ($t = strtotime($text)) !== false ? date('Y-m-d', $t) : throw new \DomainException("„{$text}“ ist kein Datum."),
            self::JaNein => in_array(mb_strtolower($text), ['ja', '1', 'true'], true) ? 'ja'
                : (in_array(mb_strtolower($text), ['nein', '0', 'false'], true) ? 'nein' : throw new \DomainException('Bitte „ja“ oder „nein“.')),
            self::Auswahl => in_array($text, $auswahlwerte ?? [], true) ? $text : throw new \DomainException("„{$text}“ steht nicht in der Auswahl."),
        };
    }

    /** Gespeicherten Wert anzeigen */
    public function anzeigen(string $wert): string
    {
        return match ($this) {
            self::Zahl => str_replace('.', ',', $wert),
            self::Datum => Anzeige::datum($wert),
            default => $wert,
        };
    }
}

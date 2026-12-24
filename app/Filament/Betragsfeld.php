<?php

declare(strict_types=1);

namespace App\Filament;

use App\Kassenbuch\Betrag;
use App\Kassenbuch\Tabellenformat\KassenbuchTabelleLesen;
use Filament\Forms\Components\TextInput;

/**
 * Ein Eingabefeld für Geldbeträge, überall gleich (Analyse 20.11.2026): Man tippt wie gewohnt „1.234,50“, „24“ oder
 * „12.50“; angezeigt wird ein vorhandener Wert deutsch („1.234,50“), in den Formulardaten steht er als „1234.50“.
 *
 * Vorher gab es drei Arten: im Kassenbuch deutsche Schreibweise, sonst ein Zahlenfeld des Browsers (kein Komma,
 * kein Tausenderpunkt) oder ein Textfeld mit eigenem Muster und str_replace(',', '.') in der Seite.
 */
final class Betragsfeld
{
    /**
     * @param  string|null  $mindestens  kleinster erlaubter Betrag als „0.01“; null = auch negativ
     * @param  bool  $nullErlaubt  false, wo die Datenbank 0 abweist (Beleg, Umsatz, Buchungszeile): Die Meldung
     *                             steht dann gleich am Feld statt nach dem Speichern (23.11.2026)
     */
    public static function make(string $name, string $label, ?string $mindestens = '0.01', bool $nullErlaubt = true): TextInput
    {
        return TextInput::make($name)->label($label)->suffix('€')
            ->placeholder($mindestens === null ? 'z. B. -22,13' : 'z. B. 1.234,50')
            ->formatStateUsing(fn (mixed $state): mixed => is_numeric($state)
                ? number_format((float) $state, 2, ',', '.') : $state)
            ->dehydrateStateUsing(fn (mixed $state): ?string => self::lesen($state) ?? (filled($state) ? (string) $state : null))
            ->rule(fn (): \Closure => function (string $attribut, mixed $wert, \Closure $fehler) use ($mindestens, $nullErlaubt): void {
                if (blank($wert)) {
                    return;
                }
                $betrag = self::lesen($wert);
                if ($betrag === null) {
                    $fehler('Bitte einen Betrag wie 1.234,50 eingeben.');
                } elseif (! $nullErlaubt && Betrag::cent($betrag) === 0) {
                    $fehler('Der Betrag darf nicht 0 sein.');
                } elseif ($mindestens !== null && Betrag::cent($betrag) < Betrag::cent($mindestens)) {
                    $fehler('Der Betrag muss mindestens '.number_format((float) $mindestens, 2, ',', '.').' € sein.');
                }
            });
    }

    /** „1.234,50“, „24“, „12.50“ → "1234.50"; null, wenn leer oder kein Betrag */
    public static function lesen(mixed $eingabe): ?string
    {
        try {
            $betrag = KassenbuchTabelleLesen::betrag($eingabe);

            return $betrag === null ? null : Betrag::pruefen($betrag);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }
}

<?php

declare(strict_types=1);

namespace App\Filament;

use App\Filament\Seiten\Mitglieder\Kontohinweis;
use App\Kassenbuch\Geldkonten;
use App\Zugang\Recht;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Html;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Support\Facades\Gate;

/**
 * Felder einer Bankverbindung, einmal gebaut (Analyse Dialoge 1.12.2026). Vorher stand das IBAN-Feld achtmal einzeln
 * da: mal 40, mal 42 Zeichen lang, mit drei verschiedenen Prüfungen oder gar keiner. Dann meldete erst der Dienst
 * beim Speichern einen Fehler, oben rechts statt am Feld.
 *
 *  - iban():         prüft Länge und Prüfziffer wie Geldkonten::ibanGueltig() (dieselbe Regel wie in den Diensten),
 *                    Leerzeichen sind erlaubt. Leer ist erlaubt, Pflicht macht der Dialog mit ->required().
 *  - bic():          optional, 8 oder 11 Zeichen
 *  - kontoinhaber(): nur, wenn das Konto nicht der Person selbst gehört (so, wie die Bank den Inhaber führt)
 *  - kontohinweis(): „Dieses Konto nutzen auch: …“ zur eingegebenen IBAN (Fachkonzept 6.4), nur mit Recht auf Bankdaten
 */
final class Bankfelder
{
    /** Längste IBAN der Welt hat 34 Zeichen, mit Leerzeichen in Vierergruppen 42 */
    public const int IBAN_EINGABE = 42;

    public static function iban(string $name = 'iban', string $label = 'IBAN'): TextInput
    {
        return TextInput::make($name)->label($label)->maxLength(self::IBAN_EINGABE)
            ->placeholder('DE.. .... .... .... .... ..')
            ->rule(fn (): \Closure => function (string $attribute, mixed $value, \Closure $fail): void {
                if (is_string($value) && trim($value) !== '' && ! Geldkonten::ibanGueltig($value)) {
                    $fail('Die IBAN stimmt nicht: Länge oder Prüfziffer passen nicht.');
                }
            });
    }

    public static function bic(string $name = 'bic'): TextInput
    {
        return TextInput::make($name)->label('BIC')->maxLength(11)->placeholder('optional')
            ->rule('nullable')->rule('regex:/^\s*[A-Za-z]{6}[A-Za-z0-9]{2}([A-Za-z0-9]{3})?\s*$/');
    }

    public static function kontoinhaber(string $platzhalter = 'leer = die Person selbst', string $label = 'Kontoinhaber, falls abweichend'): TextInput
    {
        return TextInput::make('kontoinhaber')->label($label)->maxLength(70)->placeholder($platzhalter);
    }

    /**
     * Hinweis unter dem IBAN-Feld, wenn andere Partner dasselbe Konto nutzen. Das IBAN-Feld braucht dafür
     * ->live(onBlur: true).
     *
     * @param  \Closure(Get, mixed): ?int  $partner  Partner, dem das Konto gehört (er selbst zählt nicht mit)
     */
    public static function kontohinweis(\Closure $partner, string $feld = 'iban'): Html
    {
        // Wer keine Bankdaten sehen darf, erfährt auch nicht, wem ein Konto sonst gehört (Fachkonzept 6.4)
        return Html::make(fn (Get $get, mixed $livewire): string => Gate::allows(Recht::BankdatenSehen->value)
            ? Kontohinweis::zurIban($get($feld), $partner($get, $livewire)) : '')
            ->columnSpanFull();
    }
}

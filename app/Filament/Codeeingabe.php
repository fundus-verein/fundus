<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Forms\Components\OneTimeCodeInput;
use Filament\Forms\Components\TextInput;

/**
 * Eingabe der Anmeldecodes (19.11.2026).
 *
 * Betrifft jede Code-Eingabe des zweiten Faktors, ohne dass eine Maske etwas tun muss: die Abfrage nach dem
 * Kennwort, das Einrichten in „Profil“, Abschalten und neue Wiederherstellungscodes (alle aus Filament), dazu das
 * Feld für den Wiederherstellungscode.
 *
 *  - Fokus: Die Felder erscheinen erst nach einer Livewire-Antwort (Kennwort geprüft, Dialog geöffnet). Das
 *    HTML-Attribut autofocus greift nur beim ersten Laden einer Seite; darum setzt Alpine den Fokus beim Erscheinen
 *    (x-init). So kann man den Code aus der App gleich eintippen, ohne erst ins Feld zu klicken.
 *  - Zentriert: Kästchen und Beschriftung stehen in der Mitte, die Ziffern mittig im Kästchen (Stil in
 *    resources/views/filament/teile/kompakt.blade.php, Klassen fi-one-time-code-input-ctn und fu-code).
 */
final class Codeeingabe
{
    /** Der Name, den Filament dem Feld für den Wiederherstellungscode gibt (AppAuthentication) */
    private const string WIEDERHERSTELLUNGSCODE = 'recoveryCode';

    public static function registrieren(): void
    {
        OneTimeCodeInput::configureUsing(fn (OneTimeCodeInput $feld): OneTimeCodeInput => $feld
            ->extraAlpineAttributes(['x-init' => "\$nextTick(() => \$el.querySelector('input')?.focus())"], merge: true)
            ->extraFieldWrapperAttributes(['class' => 'fu-code'], merge: true));

        TextInput::configureUsing(function (TextInput $feld): void {
            if ($feld->getName() !== self::WIEDERHERSTELLUNGSCODE) {
                return;
            }
            $feld->extraInputAttributes(['x-init' => '$nextTick(() => $el.focus())'], merge: true)
                ->extraFieldWrapperAttributes(['class' => 'fu-code'], merge: true);
        });
    }
}

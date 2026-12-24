<?php

declare(strict_types=1);

namespace App\Filament;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;

/**
 * Der Knopf „Testmail an mich“ in Dialogen, die Mails erzeugen (19.11.2026, App\Kommunikation\Testmail).
 *
 * Er sendet das Formular des Dialogs mit dem Argument `testmail` ab. Die Aktion erkennt das (istTest), schickt die
 * Testmail an die eigene Adresse, meldet das Ergebnis und lässt den Dialog offen (melden), damit man danach mit
 * denselben Angaben wirklich erzeugen oder senden kann.
 */
final class TestmailKnopf
{
    public static function fuss(Action $action): Action
    {
        $adresse = Auth::user()?->email;

        return $action->makeModalSubmitAction('testmail', ['testmail' => true])
            ->label('Testmail an mich')->color('gray')->icon('heroicon-o-paper-airplane')
            ->tooltip($adresse === null ? null : "Schickt die Mail nur an deine eigene Adresse {$adresse}");
    }

    /** @param  array<string, mixed>  $arguments */
    public static function istTest(array $arguments): bool
    {
        return (bool) ($arguments['testmail'] ?? false);
    }

    /** Das angemeldete Konto; die Testmail geht nur an dessen Adresse */
    public static function ich(): User
    {
        $user = Auth::user();
        if (! $user instanceof User) {
            throw new \DomainException('Nur angemeldet.');
        }

        return $user;
    }

    /**
     * Ergebnis melden und den Dialog offen lassen.
     *
     * @param  array{ok: bool, text: string}  $ergebnis
     */
    public static function melden(array $ergebnis, Action $action): void
    {
        Notification::make()->title($ergebnis['ok'] ? 'Testmail' : 'Testmail fehlgeschlagen')->body($ergebnis['text'])
            ->status($ergebnis['ok'] ? 'success' : 'danger')->send();
        $action->halt();
    }
}

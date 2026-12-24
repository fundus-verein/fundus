<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Http\Middleware\AbmeldungNachInaktivitaet;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Hört auf die Anmelde-Ereignisse von Laravel und schreibt sie ins Anmeldeprotokoll (17.5).
 * Registriert in AppServiceProvider::boot().
 */
final class AnmeldeereignisseProtokollieren
{
    public function __construct(private readonly Anmeldeprotokoll $protokoll) {}

    public function subscribe(Dispatcher $ereignisse): void
    {
        $ereignisse->listen(Login::class, function (Login $e): void {
            $this->protokoll->eintragen(Anmeldeereignis::Anmeldung, $this->id($e->user->getAuthIdentifier()));
        });
        $ereignisse->listen(Failed::class, function (Failed $e): void {
            $email = $e->credentials['email'] ?? null;
            $this->protokoll->eintragen(
                Anmeldeereignis::Fehlversuch,
                $this->id($e->user?->getAuthIdentifier()),
                is_string($email) ? $email : null,
            );
        });
        $ereignisse->listen(Logout::class, function (Logout $e): void {
            // Die automatische Abmeldung hat schon "Zeitablauf" eingetragen.
            if (request()->attributes->get(AbmeldungNachInaktivitaet::SCHLUESSEL) === true) {
                return;
            }
            $this->protokoll->eintragen(Anmeldeereignis::Abmeldung, $this->id($e->user->getAuthIdentifier()));
        });
        $ereignisse->listen(PasswordReset::class, function (PasswordReset $e): void {
            $this->protokoll->eintragen(Anmeldeereignis::KennwortZurueckgesetzt, $this->id($e->user->getAuthIdentifier()));
        });
    }

    private function id(mixed $kennung): ?int
    {
        return is_int($kennung) ? $kennung : (is_numeric($kennung) ? (int) $kennung : null);
    }
}

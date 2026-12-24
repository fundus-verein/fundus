<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Models\User;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Password;

/**
 * Schickt einer Person den Link, mit dem sie ihr Kennwort selbst setzt (neues Konto,
 * Ersteinrichtung). Der Link führt auf die Seite der Verwaltungsoberfläche und ist
 * 60 Minuten gültig (config/auth.php). Niemand außer der Person kennt danach das Kennwort.
 */
final class KennwortLink
{
    /** @return string Status von Laravel, z. B. Password::RESET_LINK_SENT */
    public function senden(string $email): string
    {
        return Password::sendResetLink(['email' => $email], function (User $user, string $token): void {
            $nachricht = app(ResetPassword::class, ['token' => $token]);
            $panel = Filament::getPanel('verwaltung')
                ?? throw new \LogicException('Die Verwaltungsoberfläche ist nicht registriert.');
            $nachricht->url = $panel->getResetPasswordUrl($token, $user);
            $user->notify($nachricht);
        });
    }
}

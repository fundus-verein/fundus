<?php

declare(strict_types=1);

namespace App\Filament\Seiten;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/**
 * „Kennwort vergessen“ in der Verwaltung: Link anfordern.
 *
 * Gegenüber Filament zwei Änderungen (19.11.2026):
 *  - Gibt es zur Adresse kein Konto, meldet die Seite dasselbe wie beim Versand. Sonst ließe sich durch Ausprobieren
 *    herausfinden, wer ein Verwaltungskonto hat (TOMs, Vertraulichkeit).
 *  - Die Bestätigung sagt, wie lange der Link gilt und dass ein weiterer Link den vorigen ungültig macht. Genau
 *    daran war das Zurücksetzen gescheitert: Laravel speichert je Konto nur einen Link.
 */
final class KennwortAnfordern extends RequestPasswordReset
{
    protected function getFailureNotification(string $status): Notification
    {
        if ($status === Password::INVALID_USER) {
            return $this->getSentNotification(Password::RESET_LINK_SENT);
        }

        return Notification::make()->title(__($status))->danger()->persistent();
    }

    protected function getSentNotification(string $status): Notification
    {
        $minuten = (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire', 60);

        return Notification::make()
            ->title(__(Password::RESET_LINK_SENT))
            ->body("Der Link gilt {$minuten} Minuten. Bitte nimm den Link aus der neuesten E-Mail: "
                .'Jeder weitere angeforderte Link macht den vorigen ungültig.')
            ->success()
            ->persistent();
    }
}

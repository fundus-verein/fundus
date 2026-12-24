<?php

declare(strict_types=1);

namespace App\Filament\Seiten;

use App\Models\User;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\PasswordResetResponse;
use Filament\Auth\Pages\PasswordReset\ResetPassword;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Neues Kennwort über den Link aus der E-Mail setzen (Verwaltung).
 *
 * Am 19.11.2026 ließ sich trotz zweier gleicher Eingaben kein Kennwort setzen, und die Meldungen kamen als rohe
 * Schlüssel („passwords.sent“). Wahrscheinliche Ursache: Laravel speichert je Konto genau einen Link; wer einen zweiten anfordert, macht den ersten
 * ungültig, und die Meldung dazu war nicht übersetzt. Gegenüber Filament ändert diese Seite deshalb:
 *  - Beim Öffnen prüft sie, ob der Link noch gilt. Gilt er nicht, geht es gleich zur Seite „Link anfordern“ mit
 *    einer klaren Meldung, statt dass man erst zwei Kennwörter tippt.
 *  - Ein neues Konto darf sein Kennwort schon setzen, bevor seine Rolle freigegeben ist; nur gesperrte Konten nicht.
 *  - Sie prüft die Eingaben, bevor die Versuchsbremse zählt. Ein zu kurzes Kennwort oder ein Tippfehler in der
 *    Wiederholung verbraucht so keinen der zwei Versuche je Minute.
 * Das Öffnen der Seite selbst ändert nichts am Link; man kann sie beliebig oft öffnen.
 */
final class KennwortSetzen extends ResetPassword
{
    #[Unexposed]
    public function mount(?string $email = null, #[\SensitiveParameter] ?string $token = null): void
    {
        self::alleAbmelden();
        parent::mount($email, $token);

        if (! $this->linkGilt()) {
            Notification::make()->title(__(Password::INVALID_TOKEN))->danger()->persistent()->send();
            $this->redirect(Filament::getRequestPasswordResetUrl() ?? Filament::getLoginUrl());
        }
    }

    /**
     * Wer einen Link „Kennwort setzen“ oder „Kennwort zurücksetzen“ öffnet, will sich gleich als die Person des Links
     * anmelden. Deshalb meldet das Öffnen jedes Konto ab, das in diesem Browser angemeldet ist, Verwaltung wie Portal
     * (Wunsch 20.11.2026). Vorher leitete Filament eine angemeldete Person einfach auf die Startseite um, etwa den
     * Administrator, der den Link für ein neues Konto selbst ausprobiert, und der Link schien nicht zu funktionieren.
     */
    private static function alleAbmelden(): void
    {
        $angemeldet = false;
        foreach (array_keys((array) config('auth.guards')) as $guard) {
            if (Auth::guard($guard)->check()) {
                Auth::guard($guard)->logout();
                $angemeldet = true;
            }
        }
        if ($angemeldet && request()->hasSession()) {
            request()->session()->invalidate();
            request()->session()->regenerateToken();
        }
    }

    #[Exposed]
    public function resetPassword(): ?PasswordResetResponse
    {
        // Erst die Eingaben prüfen (Mindestlänge, Wiederholung); Fehler zeigt das Formular am Feld.
        $data = $this->form->getState();

        try {
            $this->rateLimit(2);
        } catch (TooManyRequestsException $exception) {
            $this->getRateLimitedNotification($exception)?->send();

            return null;
        }

        if ($this->isResetPasswordRateLimited($this->email)) {
            return null;
        }

        $data['email'] = $this->email;
        $data['token'] = $this->token;
        $gesperrt = false;
        $ohneRolle = false;

        $status = Password::broker(Filament::getAuthPasswordBroker())->reset(
            $this->getCredentialsFromFormData($data),
            function (CanResetPassword|Model|Authenticatable $user) use ($data, &$gesperrt, &$ohneRolle): void {
                // Gesperrte Konten bekommen kein neues Kennwort. Ein neues Konto ohne freigegebene Rolle aber schon:
                // Der Link kommt beim Anlegen, die Rolle oft erst nach der Zweitfreigabe (Filament hätte hier abgelehnt).
                if (! $user instanceof User || $user->istGesperrt()) {
                    $gesperrt = true;

                    return;
                }
                $panel = Filament::getCurrentOrDefaultPanel();
                $ohneRolle = $panel === null || ! $user->canAccessPanel($panel);
                // users ist protokolliert: eigene Transaktion mit Vorgang (E-07, Kontextpflicht)
                DB::transaction(function () use ($user, $data): void {
                    Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Kennwort über Link gesetzt', bezug: 'users:'.$user->id);
                    $user->forceFill([
                        'password' => Hash::make((string) $data['password']),
                        'remember_token' => Str::random(60),
                    ])->save();
                });

                event(new PasswordReset($user));
            },
        );

        if ($gesperrt) {
            $status = Password::INVALID_USER;
        }

        if ($status === Password::PASSWORD_RESET) {
            $meldung = Notification::make()->title(__($status))->success();
            if ($ohneRolle) {
                $meldung->body('Anmelden kannst du dich, sobald dein Konto eine freigegebene Rolle hat. Bitte frag beim Administrator nach.')->persistent();
            }
            $meldung->send();

            return app(PasswordResetResponse::class);
        }

        Notification::make()->title(__($status))->danger()->persistent()->send();

        return null;
    }

    /** Gilt der Link aus der E-Mail noch (Konto vorhanden, Token passt und ist nicht abgelaufen)? */
    private function linkGilt(): bool
    {
        if (blank($this->email) || blank($this->token)) {
            return false;
        }
        $broker = Password::broker(Filament::getAuthPasswordBroker());
        if (! $broker instanceof PasswordBroker) {
            return true;  // fremder Broker: wie Filament erst beim Absenden prüfen
        }
        $user = $broker->getUser(['email' => $this->email]);

        return $user !== null && $broker->tokenExists($user, (string) $this->token);
    }
}

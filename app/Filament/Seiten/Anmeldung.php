<?php

declare(strict_types=1);

namespace App\Filament\Seiten;

use App\Zugang\Anmeldeereignis;
use App\Zugang\Anmeldeprotokoll;
use App\Zugang\DemoAnmeldung;
use App\Zugang\GemerkteSeite;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Anmeldeseite der Verwaltung: die von Filament, ergänzt um das Anmeldeprotokoll (17.5).
 *
 * Erfolgreiche Anmeldungen und falsche Kennwörter meldet Laravel als Ereignis
 * (App\Zugang\AnmeldeereignisseProtokollieren). Zwei Fälle sieht nur diese Seite:
 * ein falscher zweiter Faktor und die vorübergehende Sperre nach zu vielen Versuchen.
 *
 * Drossel je Konto (Sicherheitsprüfung 19.11.2026, M3): Filament zählt Kennwortversuche nur je
 * IP-Adresse. Wer viele Adressen hat, könnte ein Konto so ohne Grenze durchprobieren. Darum zählt diese
 * Seite zusätzlich je eingegebener Adresse; den zweiten Faktor zählt Filament schon je Konto. Die Grenze
 * ist eine Schutzregel und darum fest (5.12).
 */
final class Anmeldung extends Login
{
    /** Fehlversuche je Konto, danach Sperre */
    private const int FEHLVERSUCHE_JE_KONTO = 10;

    /** Dauer der Sperre und Zeitfenster der Zählung */
    private const int SPERRE_SEKUNDEN = 15 * 60;

    public function authenticate(): ?LoginResponse
    {
        $schluessel = $this->kontoSchluessel();
        if ($schluessel !== null && RateLimiter::tooManyAttempts($schluessel, self::FEHLVERSUCHE_JE_KONTO)) {
            $this->getRateLimitedNotification(new TooManyRequestsException(
                self::class, 'authenticate', (string) request()->ip(), RateLimiter::availableIn($schluessel),
            ))?->send();

            return null;
        }

        try {
            $antwort = parent::authenticate();
        } catch (ValidationException $fehler) {
            if ($schluessel !== null) {
                RateLimiter::hit($schluessel, self::SPERRE_SEKUNDEN);
            }
            // Ist noch eine Zwei-Faktor-Abfrage offen, war das Kennwort richtig und der Code falsch.
            // Bei falschem Kennwort setzt Filament den Wert vorher zurück.
            if (filled($this->userUndertakingMultiFactorAuthentication)) {
                $user = $this->getUserUndertakingMultiFactorAuthentication();
                $id = $user?->getAuthIdentifier();
                app(Anmeldeprotokoll::class)->eintragen(Anmeldeereignis::ZweiterFaktorFalsch, is_int($id) ? $id : null);
            }

            throw $fehler;
        }
        if ($antwort !== null && $schluessel !== null) {
            RateLimiter::clear($schluessel);
        }
        // Angemeldet (auch wenn danach noch der zweite Faktor eingerichtet wird): zur gemerkten Seite nur mit Recht
        if (auth()->check()) {
            GemerkteSeite::bereinigen();
        }

        return $antwort;
    }

    private function kontoSchluessel(): ?string
    {
        $email = $this->data['email'] ?? null;
        if (! is_string($email) || trim($email) === '') {
            return null;
        }

        return 'anmeldung-konto:'.hash('sha256', mb_strtolower(trim(DemoAnmeldung::email($email))));
    }

    /** Im Devcontainer auch Kurznamen ("admin") statt E-Mail-Adresse. */
    protected function getEmailFormComponent(): Component
    {
        if (! DemoAnmeldung::aktiv()) {
            return parent::getEmailFormComponent();
        }

        return TextInput::make('email')
            ->label('Kurzname oder E-Mail')
            ->placeholder('admin, vorsitz, kasse …')
            ->required()
            ->autocomplete('username')
            ->autofocus();
    }

    /** @param  array<string, mixed>  $data */
    protected function getCredentialsFromFormData(#[\SensitiveParameter] array $data): array
    {
        $daten = parent::getCredentialsFromFormData($data);
        $daten['email'] = DemoAnmeldung::email((string) $daten['email']);

        return $daten;
    }

    protected function getRateLimitedNotification(TooManyRequestsException $exception): ?Notification
    {
        $email = $this->data['email'] ?? null;
        app(Anmeldeprotokoll::class)->eintragen(Anmeldeereignis::Gesperrt, email: is_string($email) ? $email : null);

        return parent::getRateLimitedNotification($exception);
    }
}

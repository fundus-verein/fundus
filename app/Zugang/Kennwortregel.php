<?php

declare(strict_types=1);

namespace App\Zugang;

use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Validation\Rules\Password;

/**
 * Eine Kennwortregel für Verwaltung und Portal (Sicherheitsprüfung 19.11.2026, M3).
 *
 * Bisher verlangte die Verwaltung die Filament-Vorgabe von 8 Zeichen, das Portal 10. Jetzt gilt überall
 * `Password::defaults()` mit der Länge aus dem Vereinsparameter `anmeldung.kennwort_mindestlaenge`
 * (Leitplanke mindestens 10). Ein Abgleich mit Listen bekannter Kennwörter (uncompromised) bleibt aus,
 * weil er einen fremden Dienst fragen müsste (TOMs: nichts von fremden Servern).
 */
final class Kennwortregel
{
    /** Rückfall, solange die Datenbank (noch) nicht antwortet, z. B. während der Einrichtung */
    private const int RUECKFALL = 12;

    public static function registrieren(): void
    {
        Password::defaults(static fn (): Password => Password::min(self::mindestlaenge())->max(255));
    }

    public static function mindestlaenge(): int
    {
        try {
            return max(10, (int) app(Vereinsparameter::class)->wert('anmeldung.kennwort_mindestlaenge', now()->toDateString()));
        } catch (\Throwable) {
            return self::RUECKFALL;
        }
    }
}

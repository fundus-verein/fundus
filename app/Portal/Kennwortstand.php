<?php

declare(strict_types=1);

namespace App\Portal;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Session\Session;

/**
 * Bindet eine Portalsitzung an das Kennwort, das bei der Anmeldung galt (22.12.2026, N-03): Setzt das Mitglied ein
 * neues, etwa weil jemand anderes angemeldet ist, endet jede andere Sitzung mit ihrer nächsten Anfrage (PortalAnmeldung).
 *
 * Laravels AuthenticateSession passt hier nicht: Sie prüft die Anmeldung der Verwaltung, nicht die des Portals.
 */
final class Kennwortstand
{
    private const string SCHLUESSEL = 'portal.kennwortstand';

    /** Bei jeder Anmeldung im Portal (Ereignis Login) */
    public static function anmelden(Login $ereignis): void
    {
        if ($ereignis->guard === 'portal' && $ereignis->user instanceof User) {
            self::merken(session()->driver(), $ereignis->user);
        }
    }

    /** Gilt die Sitzung noch? Eine ohne Vermerk (von vor diesem Schutz) gilt und bekommt ihn jetzt. */
    public static function gilt(Session $sitzung, User $user): bool
    {
        $stand = $sitzung->get(self::SCHLUESSEL);
        // Für jedes Konto eigens: Meldet sich im selben Browser jemand anderes an, gilt dessen Kennwort
        if (! is_array($stand) || ($stand['konto'] ?? null) !== (int) $user->id) {
            self::merken($sitzung, $user);

            return true;
        }

        return hash_equals((string) $stand['stand'], self::stand($user));
    }

    private static function merken(Session $sitzung, User $user): void
    {
        $sitzung->put(self::SCHLUESSEL, ['konto' => (int) $user->id, 'stand' => self::stand($user)]);
    }

    /** Prüfwert des Kennwort-Hashes: Die Sitzung soll den Hash selbst nicht enthalten */
    private static function stand(User $user): string
    {
        return hash_hmac('sha256', (string) $user->getAuthPassword(), (string) config('app.key'));
    }
}

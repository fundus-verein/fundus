<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Portal\Kennwortstand;
use App\Portal\Portalzugang;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nur angemeldete Konten, die heute einer Person zugeordnet und nicht gesperrt sind. Wird ein Konto
 * gesperrt, die Zuordnung beendet oder das Kennwort neu gesetzt (auf einem anderen Gerät), endet die Kennwortstand mit der nächsten Anfrage.
 */
final class PortalAnmeldung
{
    public function __construct(private readonly Portalzugang $zugang) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('portal')->user();
        // Frisch aus der Datenbank: Eine Sperre wirkt sofort, auch in einer laufenden Sitzung
        $frisch = $user instanceof User ? $user->fresh() : null;
        if (! $frisch instanceof User || ! $this->zugang->darfInsPortal($frisch) || ! Kennwortstand::gilt($request->session(), $frisch)) {
            if ($user !== null) {
                Auth::guard('portal')->logout();
                $request->session()->invalidate();
            }

            // guest(): nach der Anmeldung zurück auf die angeklickte Seite, etwa den Lastschrift-Link aus dem Mail-Fuß
            return redirect()->guest(route('portal.anmelden'));
        }

        return $next($request);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Portal\Portalfunktionen;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Eine Portaladresse ist nur erreichbar, wenn der Verein die Funktion eingeschaltet hat (App\Portal\Portalfunktionen,
 * Fachkonzept 15.2). Sonst 404 wie bei einem ausgeschalteten Portal, nicht 403: Es gibt die Funktion dann schlicht nicht.
 * Gebrauch in routes/portal.php: ->middleware(PortalFunktion::class.':beitraege')
 */
final class PortalFunktion
{
    public function __construct(private readonly Portalfunktionen $funktionen) {}

    public function handle(Request $request, Closure $next, string $funktion): Response
    {
        abort_unless($this->funktionen->an($funktion), 404);

        return $next($request);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Portal\Portalzugang;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Das Portal ist nur erreichbar, wenn der Verein es eingeschaltet hat (Vereinsparameter portal.aktiv). */
final class PortalAktiv
{
    public function __construct(private readonly Portalzugang $zugang) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless($this->zugang->aktiv(), 404);

        return $next($request);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Protokoll\Kontext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Setzt für jede Anfrage, wer angemeldet ist, damit das Änderungsprotokoll es mitschreibt.
 *
 * Danach wird der Wert zurückgesetzt: Bleibt die Datenbankverbindung über die Anfrage hinaus bestehen
 * (in den Tests und in einem Worker-Betrieb von FrankenPHP, den Fundus heute nicht nutzt), darf die
 * nächste Anfrage nicht unter fremdem Namen schreiben.
 */
final class ProtokollBenutzer
{
    public function handle(Request $request, Closure $next): Response
    {
        // Im Portal zählt die Portal-Anmeldung (eigener Guard), sonst die der Verwaltung
        $id = $request->is('portal', 'portal/*') ? Auth::guard('portal')->id() : Auth::id();
        Kontext::benutzer(is_int($id) ? $id : null);

        try {
            return $next($request);
        } finally {
            Kontext::benutzer(null);
        }
    }
}

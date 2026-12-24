<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Die Partneransicht darf im Seitenpanel über einer Liste erscheinen (30.11.2026). Das Panel lädt sie mit ?eingebettet=1 in einen Rahmen derselben Herkunft. Sonst verbietet
 * der Webserver jedes Einbetten (Caddyfile: X-Frame-Options DENY, frame-ancestors 'none'); diese Antwort erlaubt es nur
 * für Fundus selbst. Die übrige Content-Security-Policy ist dieselbe wie im Caddyfile (CSP, geprüft von
 * PartnerpanelTest), weil der Webserver sie nur setzt, wenn die Anwendung keine eigene schickt.
 */
final class PartnerEinbetten
{
    public const string CSP = "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; worker-src 'self' blob:; object-src 'none'; base-uri 'self'; form-action 'self'; frame-ancestors 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $antwort = $next($request);
        if ($request->isMethod('GET') && $request->boolean('eingebettet') && $request->routeIs(PartnerAnsicht::getRouteName())) {
            $antwort->headers->set('X-Frame-Options', 'SAMEORIGIN');
            $antwort->headers->set('Content-Security-Policy', self::CSP);
        }

        return $antwort;
    }
}

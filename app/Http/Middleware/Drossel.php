<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Formulare\Absendernetz;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Auth;

/**
 * Zugriffsgrenzen mit einem eigenen Zähler je Zweck (Fachkonzept 15.4, 22.12.2026). Ersetzt Laravels `throttle`.
 *
 * Laravel zählt `throttle:10,1` je Absender über alle Adressen hinweg zusammen. Wer die Verwaltung offen hatte, bekam darum
 * beim Anmelden oder Kündigen im Portal „Too Many Requests“. Hier zählt jede Route für sich, und zwar:
 *   - im Portal je angemeldetem Konto (eine Schule oder Familie teilt sich oft eine IP-Adresse),
 *   - in der Verwaltung je Konto,
 *   - sonst je Absender, bei IPv6 je /64-Netz (Absendernetz).
 * Die Grenzen selbst stehen fest an der Route (Schutzregel, 5.12).
 */
final class Drossel extends ThrottleRequests
{
    protected function resolveRequestSignature($request): string
    {
        return self::schluessel($request);
    }

    public static function schluessel(Request $request): string
    {
        $route = $request->route();
        $zweck = $request->method().' '.($route === null ? $request->path() : $route->uri());

        return sha1($zweck.'|'.(self::konto($request) ?? 'netz '.Absendernetz::schluessel($request->ip())));
    }

    private static function konto(Request $request): ?string
    {
        // Ohne Sitzung (Kalender-Abo, App-Symbole) gibt es kein angemeldetes Konto
        if (! $request->hasSession()) {
            return null;
        }
        $portal = $request->is('portal', 'portal/*');
        $user = Auth::guard($portal ? 'portal' : 'web')->user();

        return $user instanceof User ? ($portal ? 'portal ' : 'verwaltung ').$user->id : null;
    }
}

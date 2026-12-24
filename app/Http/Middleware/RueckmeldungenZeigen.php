<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Filament\Rueckmeldung;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Zeigt Rückmeldungen aus dem Hintergrund (App\Filament\Rueckmeldung), etwa „Adressabgleich fertig“.
 *
 * Läuft vor der Seite, damit Filament den Hinweis beim Rendern mitnimmt: Bei einem Seitenaufruf zeigt ihn die Seite
 * selbst, bei einem Livewire-Aufruf (Klick, Abfrage im Hintergrund) schickt Filament ihn hinterher. Die Middleware ist
 * „persistent“ eingehängt und gilt darum auch für Livewire-Aufrufe. Landet ein Hinweis in einer Antwort ohne Seite
 * (Datei), bleibt er in der Sitzung und erscheint auf der nächsten Seite.
 */
final class RueckmeldungenZeigen
{
    public function handle(Request $request, Closure $next): Response
    {
        $id = Auth::id();
        if (is_int($id)) {
            Rueckmeldung::zeigen($id);
        }

        return $next($request);
    }
}

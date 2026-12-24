<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Filament\Seiten\Vertraulichkeit as Seite;
use App\Zugang\Vertraulichkeit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Vor dem ersten Blick auf Daten die Verpflichtung auf Vertraulichkeit bestätigen (Fachkonzept 17.7). Jede Seite der
 * Verwaltung leitet auf die Bestätigung um, solange die geltende Fassung nicht bestätigt ist. Ausgenommen sind die
 * Bestätigung selbst, Anmeldung, Abmeldung und die Einrichtung des zweiten Faktors (Routen „….auth.…“) sowie
 * Livewire-Aufrufe: Die gehen nur von einer Seite aus, die man vorher laden musste.
 */
final class VertraulichkeitBestaetigen
{
    public function __construct(private readonly Vertraulichkeit $vertraulichkeit) {}

    public function handle(Request $request, Closure $next): Response
    {
        $id = Auth::id();
        $route = (string) $request->route()?->getName();
        if (! is_int($id) || $request->hasHeader('X-Livewire') || str_contains($route, '.auth.')
            || $route === Seite::getRouteName() || ! $this->vertraulichkeit->offen($id, now()->toDateString())) {
            return $next($request);
        }

        return $request->expectsJson()
            ? response()->json(['message' => 'Bitte zuerst die Verpflichtung auf Vertraulichkeit bestätigen.'], 403)
            : redirect()->to(Seite::getUrl());
    }
}

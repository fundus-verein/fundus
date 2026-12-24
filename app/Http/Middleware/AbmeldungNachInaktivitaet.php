<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Anmeldeereignis;
use App\Zugang\Anmeldeprotokoll;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Automatische Abmeldung nach Inaktivität (Fachkonzept 17.5).
 *
 * Die Dauer ist der Vereinsparameter anmeldung.abmeldung_nach_minuten (Leitplanke 5 bis 240).
 * Die Sitzung selbst lebt länger (SESSION_LIFETIME = Obergrenze der Leitplanke); maßgeblich ist
 * diese Prüfung, weil sie den Parameter zum Zeitpunkt der Anfrage liest.
 */
final class AbmeldungNachInaktivitaet
{
    public const string SCHLUESSEL = 'fundus.letzte_aktivitaet';

    public function __construct(
        private readonly Vereinsparameter $parameter,
        private readonly Anmeldeprotokoll $protokoll,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! Auth::check()) {
            return $next($request);
        }

        $jetzt = now();
        $minuten = (int) $this->parameter->wert('anmeldung.abmeldung_nach_minuten', $jetzt);
        $zuletzt = $request->session()->get(self::SCHLUESSEL);

        if (is_int($zuletzt) && $jetzt->getTimestamp() - $zuletzt > $minuten * 60) {
            $id = Auth::id();
            $this->protokoll->eintragen(Anmeldeereignis::Zeitablauf, is_int($id) ? $id : null);
            $request->attributes->set(self::SCHLUESSEL, true);   // keine zweite Zeile "Abmeldung"
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $ziel = Filament::getCurrentPanel()?->getLoginUrl() ?? '/';

            return $request->expectsJson() || $request->hasHeader('X-Livewire')
                ? response()->json(['message' => 'Sitzung abgelaufen.'], 419)
                : redirect()->to($ziel);
        }

        $request->session()->put(self::SCHLUESSEL, $jetzt->getTimestamp());

        return $next($request);
    }
}

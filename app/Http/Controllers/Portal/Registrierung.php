<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Jobs\PortalanfrageBearbeiten;
use App\Portal\Portalzugang;
use App\Zugang\Kennwortregel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/** Selbst registrieren mit der beim Verein hinterlegten E-Mail-Adresse (Fachkonzept 15.2, E-36). */
final class Registrierung
{
    public function __construct(private readonly Portalzugang $zugang) {}

    public function formular(): View
    {
        return view('portal.registrieren');
    }

    public function anfordern(Request $request): RedirectResponse
    {
        $daten = $request->validate(['email' => ['required', 'email', 'max:320']]);
        // Im Hintergrund, damit die Antwortzeit nichts über die Adresse verrät (N1)
        PortalanfrageBearbeiten::dispatch(PortalanfrageBearbeiten::REGISTRIERUNG, $daten['email']);

        // Immer dieselbe Antwort, ob die Adresse bekannt ist oder nicht
        return redirect()->route('portal.gesendet')->with('art', 'registrierung');
    }

    public function kennwortFormular(Request $request, int $partner): View
    {
        return view('portal.kennwort-setzen', ['email' => (string) $request->query('email'), 'mindestlaenge' => Kennwortregel::mindestlaenge(), 'knopf' => 'Zugang anlegen']);
    }

    public function abschliessen(Request $request, int $partner): RedirectResponse
    {
        $daten = $request->validate([
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);
        try {
            $user = $this->zugang->registrieren($partner, (string) $request->query('email'), $daten['password']);
        } catch (\DomainException $e) {
            return redirect()->route('portal.anmelden')->withErrors(['email' => $e->getMessage()]);
        }
        Auth::guard('portal')->login($user);
        $request->session()->regenerate();

        return redirect()->route('portal.start');
    }
}

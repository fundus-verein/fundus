<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Models\User;
use App\Portal\Portalzugang;
use App\Zugang\Kennwortregel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Kennwort im Portal setzen (Fachkonzept 15.2, E-36): für Mitglieder, die bisher nur den Anmeldelink nutzen oder ein
 * neues Kennwort möchten. Der Link dazu geht an die eigene Adresse, siehe Portalzugang::kennwortlinkSenden().
 */
final class Kennwort
{
    public function __construct(private readonly Portalzugang $zugang) {}

    public function anfordern(): RedirectResponse
    {
        $user = Auth::guard('portal')->user();
        if (! $user instanceof User) {
            abort(403);
        }
        try {
            $this->zugang->kennwortlinkSenden($user);
        } catch (\DomainException $e) {
            return redirect()->route('portal.start')->withErrors(['kennwort' => $e->getMessage()]);
        }

        return redirect()->route('portal.start')->with('status', 'Der Link zum Setzen des Kennworts ist per E-Mail unterwegs.');
    }

    public function formular(Request $request, int $user): View
    {
        return view('portal.kennwort-setzen', ['email' => (string) $request->query('email'),
            'mindestlaenge' => Kennwortregel::mindestlaenge(), 'knopf' => 'Kennwort speichern']);
    }

    public function setzen(Request $request, int $user): RedirectResponse
    {
        $daten = $request->validate(['password' => ['required', 'confirmed', Password::defaults()]]);
        try {
            $konto = $this->zugang->kennwortSetzen($user, (string) $request->query('email'), (string) $request->query('signature'), $daten['password']);
        } catch (\DomainException $e) {
            return redirect()->route('portal.anmelden')->withErrors(['email' => $e->getMessage()]);
        }
        Auth::guard('portal')->login($konto);
        $request->session()->regenerate();

        return redirect()->route('portal.start')->with('status', 'Ihr Kennwort ist gespeichert.');
    }
}

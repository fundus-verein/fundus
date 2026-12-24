<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Models\User;
use App\Portal\EigeneMerkmale;
use App\Portal\EigeneVeranstaltungen;
use App\Veranstaltungen\Anmeldestatus;
use App\Veranstaltungen\Kalenderabos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Portal › Veranstaltungen und Helferdienste (Fachkonzept 14.2, 15.2). */
final class Veranstaltungen
{
    public function __construct(private readonly EigeneVeranstaltungen $eigene, private readonly EigeneMerkmale $merkmale, private readonly Kalenderabos $abos) {}

    public function __invoke(): View
    {
        return view('portal.veranstaltungen', ['liste' => $this->eigene->liste($this->partner()),
            'abo' => $this->abos->eingeschaltet() ? $this->abos->aktiv((int) Auth::guard('portal')->id(), 'portal') : null]);
    }

    public function anmelden(Request $request, int $veranstaltung): RedirectResponse
    {
        $daten = $request->validate(['personen' => ['required', 'integer', 'min:1', 'max:99']], attributes: ['personen' => 'Personen']);

        return $this->tun(fn (): string => $this->eigene->anmelden($this->partner(), $veranstaltung, (int) $daten['personen']) === Anmeldestatus::Warteliste
            ? 'Es sind nicht genug Plätze frei. Sie stehen auf der Warteliste; wir melden uns.' : 'Sie sind angemeldet. Danke!');
    }

    public function abmelden(int $veranstaltung): RedirectResponse
    {
        return $this->tun(function () use ($veranstaltung): string {
            $this->eigene->abmelden($this->partner(), $veranstaltung);

            return 'Sie sind abgemeldet.';
        });
    }

    public function uebernehmen(int $dienst): RedirectResponse
    {
        return $this->tun(function () use ($dienst): string {
            $this->eigene->dienstUebernehmen($this->partner(), $dienst);

            return 'Sie sind eingetragen. Vielen Dank!';
        });
    }

    public function absagen(int $dienst): RedirectResponse
    {
        return $this->tun(function () use ($dienst): string {
            $this->eigene->dienstAbsagen($this->partner(), $dienst);

            return 'Ihr Dienst ist wieder frei.';
        });
    }

    /** Neuer geheimer Link für das Kalender-Abo; er steht nur auf der nächsten Seite */
    public function kalenderAbo(): RedirectResponse
    {
        $this->partner();

        return back()->with('kalenderlink', $this->abos->neu((int) Auth::guard('portal')->id(), 'portal'));
    }

    public function kalenderBeenden(): RedirectResponse
    {
        $this->partner();
        $this->abos->beenden((int) Auth::guard('portal')->id(), 'portal');

        return back()->with('status', 'Ihr Kalender-Abo ist beendet.');
    }

    /** @param  callable(): string  $schritt */
    private function tun(callable $schritt): RedirectResponse
    {
        try {
            return back()->with('status', $schritt());
        } catch (\DomainException $e) {
            return back()->withErrors(['veranstaltung' => $e->getMessage()]);
        }
    }

    private function partner(): int
    {
        $user = Auth::guard('portal')->user();

        return ($user instanceof User ? $this->merkmale->partnerDesKontos($user->id) : null) ?? abort(403);
    }
}

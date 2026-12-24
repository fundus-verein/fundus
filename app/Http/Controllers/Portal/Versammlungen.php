<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Models\User;
use App\Portal\EigeneMerkmale;
use App\Portal\EigeneVersammlungsanmeldung;
use App\Support\Protokoll\Quelle;
use App\Vorstand\Versammlungsantraege;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Portal › Mitgliederversammlung: ansehen, anmelden, abmelden (Fachkonzept 14.1, 15.2). */
final class Versammlungen
{
    public function __construct(private readonly EigeneVersammlungsanmeldung $anmeldung, private readonly EigeneMerkmale $merkmale, private readonly Versammlungsantraege $antraege) {}

    public function __invoke(): View
    {
        return view('portal.versammlungen', ['versammlungen' => $this->anmeldung->liste($this->partner()), 'antragsfaehig' => $this->antraege->offeneTermine(), 'antraege' => $this->antraege->eigene($this->partner())]);
    }

    public function anmelden(Request $request, int $versammlung): RedirectResponse
    {
        $daten = $request->validate(['teilnahme' => ['required', 'string', 'in:praesenz,online']]);
        try {
            $this->anmeldung->anmelden($this->partner(), $versammlung, $daten['teilnahme']);
        } catch (\DomainException $e) {
            return back()->withErrors(['teilnahme' => $e->getMessage()]);
        }

        return back()->with('status', 'Sie sind angemeldet. Danke!');
    }

    public function abmelden(int $versammlung): RedirectResponse
    {
        try {
            $this->anmeldung->abmelden($this->partner(), $versammlung);
        } catch (\DomainException $e) {
            return back()->withErrors(['teilnahme' => $e->getMessage()]);
        }

        return back()->with('status', 'Sie sind abgemeldet.');
    }

    public function antrag(Request $request, int $versammlung): RedirectResponse
    {
        $daten = $request->validate(['titel' => ['required', 'string', 'max:200'], 'wortlaut' => ['required', 'string', 'max:5000']], attributes: ['titel' => 'Betreff', 'wortlaut' => 'Wortlaut']);
        try {
            $this->antraege->stellen($versammlung, $this->partner(), $daten['titel'], $daten['wortlaut'], now()->toDateString(), Quelle::Portal);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['titel' => $e->getMessage()]);
        }

        return back()->with('status', 'Ihr Antrag ist eingegangen. Der Vorstand entscheidet über die Aufnahme in die Tagesordnung.');
    }

    private function partner(): int
    {
        $user = Auth::guard('portal')->user();

        return ($user instanceof User ? $this->merkmale->partnerDesKontos($user->id) : null) ?? abort(403);
    }
}

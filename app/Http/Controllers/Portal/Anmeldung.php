<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Jobs\PortalanfrageBearbeiten;
use App\Models\User;
use App\Portal\Portalsitzung;
use App\Portal\Portalzugang;
use App\Zugang\Anmeldeereignis;
use App\Zugang\Anmeldeprotokoll;
use Illuminate\Auth\Events\Failed;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

/**
 * Anmelden im Portal: mit Kennwort oder mit einem Anmeldelink per E-Mail (gleichberechtigt, E-36).
 * Anmeldung, Fehlversuch und Abmeldung landen über die Laravel-Ereignisse im Anmeldeprotokoll.
 */
final class Anmeldung
{
    /** Fehlversuche je Konto, danach Sperre (wie App\Filament\Seiten\Anmeldung) */
    private const int FEHLVERSUCHE_JE_KONTO = 10;

    /** Dauer der Sperre und Zeitfenster der Zählung */
    private const int SPERRE_SEKUNDEN = 15 * 60;

    public function __construct(
        private readonly Portalzugang $zugang,
        private readonly Anmeldeprotokoll $protokoll,
        private readonly Portalsitzung $sitzung,
    ) {}

    /**
     * Wer die Anmeldeseite öffnet, will sich (neu) anmelden. Ist im Browser noch jemand im Portal angemeldet, endet
     * diese Sitzung hier, damit am selben Gerät niemand in fremden Daten landet (27.11.2026). Fehlermeldungen
     * einer Weiterleitung hierher bleiben sichtbar: Laravel hat sie schon vor dem Abmelden an die Ansicht gegeben.
     */
    public function formular(Request $request): View
    {
        if ($this->sitzung->angemeldet() !== null) {
            $this->sitzung->sicherheitshalberAbmelden($request);
        }

        return view('portal.anmelden');
    }

    public function anmelden(Request $request): RedirectResponse
    {
        $daten = $request->validate(['email' => ['required', 'string', 'max:320'], 'password' => ['required', 'string']]);
        $email = mb_strtolower(trim($daten['email']));

        // Drossel je Konto wie in der Verwaltung (Audit 20.11.2026, B-04): Die Route zählt nur je IP-Adresse.
        // Wer viele Adressen hat, könnte ein Kennwort sonst ohne Grenze durchprobieren. Der Anmeldelink per
        // E-Mail bleibt in dieser Zeit möglich. Schutzregel, darum fest (Fachkonzept 5.12).
        $schluessel = 'portal-anmeldung-konto:'.hash('sha256', $email);
        if (RateLimiter::tooManyAttempts($schluessel, self::FEHLVERSUCHE_JE_KONTO)) {
            $this->protokoll->eintragen(Anmeldeereignis::Gesperrt, email: $email);
            $minuten = (int) ceil(RateLimiter::availableIn($schluessel) / 60);

            return back()->withInput(['email' => $daten['email']])->withErrors(['email' => "Zu viele Fehlversuche. Bitte in {$minuten} Minuten noch einmal versuchen oder einen Anmeldelink per E-Mail anfordern."]);
        }
        $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();

        // Erst prüfen, ob das Konto ins Portal darf; sonst dieselbe Meldung wie bei falschem Kennwort
        if (! $user instanceof User || ! $this->zugang->darfInsPortal($user)
            || ! Auth::guard('portal')->attempt(['email' => $user->email, 'password' => $daten['password']])) {
            if (! $user instanceof User || ! $this->zugang->darfInsPortal($user)) {
                Event::dispatch(new Failed('portal', $user, ['email' => $email]));
            }

            RateLimiter::hit($schluessel, self::SPERRE_SEKUNDEN);

            return back()->withInput(['email' => $daten['email']])
                ->withErrors(['email' => 'E-Mail-Adresse oder Kennwort stimmen nicht.']);
        }
        RateLimiter::clear($schluessel);
        $request->session()->regenerate();

        return redirect()->intended(route('portal.start'));
    }

    public function linkAnfordern(Request $request): RedirectResponse
    {
        $daten = $request->validate(['email' => ['required', 'email', 'max:320']]);
        // Im Hintergrund, damit die Antwortzeit nichts über die Adresse verrät (N1)
        PortalanfrageBearbeiten::dispatch(PortalanfrageBearbeiten::ANMELDELINK, $daten['email']);

        return redirect()->route('portal.gesendet')->with('art', 'anmeldelink');
    }

    /** Der Link aus der Mail: nur ein Knopf, damit ein Mail-Scanner ihn nicht schon beim Abrufen verbraucht (M2) */
    public function linkZeigen(): View
    {
        return view('portal.link-bestaetigen', [
            'titel' => 'Anmelden',
            'text' => 'Mit dem Knopf melden Sie sich im Mitgliederportal an. Der Link gilt nur einmal.',
            'knopf' => 'Jetzt anmelden',
        ]);
    }

    public function linkEinloesen(Request $request, int $user): RedirectResponse
    {
        $konto = $this->zugang->anmeldelinkEinloesen($user, (string) $request->query('signature'));
        if ($konto === null) {
            return redirect()->route('portal.anmelden')
                ->withErrors(['email' => 'Dieser Anmeldelink ist schon benutzt oder nicht mehr gültig. Bitte einen neuen anfordern.']);
        }
        Auth::guard('portal')->login($konto);
        $request->session()->regenerate();

        return redirect()->intended(route('portal.start'));
    }

    /** Anmeldelink einer Person ohne Konto (E-36): Das Konto entsteht erst mit dem Knopf */
    public function personLinkEinloesen(Request $request, int $partner): RedirectResponse
    {
        try {
            $konto = $this->zugang->anmeldelinkOhneKontoEinloesen($partner, (string) $request->query('email'), (string) $request->query('signature'));
        } catch (\DomainException $e) {
            return redirect()->route('portal.anmelden')->withErrors(['email' => $e->getMessage()]);
        }
        if ($konto === null) {
            return redirect()->route('portal.anmelden')
                ->withErrors(['email' => 'Dieser Anmeldelink ist schon benutzt oder nicht mehr gültig. Bitte einen neuen anfordern.']);
        }
        Auth::guard('portal')->login($konto);
        $request->session()->regenerate();

        return redirect()->intended(route('portal.start'));
    }

    /** Der Knopf „Abmelden“: nur das Portal, eine Verwaltungsanmeldung im selben Browser bleibt (App\Portal\Portalsitzung) */
    public function abmelden(Request $request): RedirectResponse
    {
        $this->sitzung->abmelden($request);

        return redirect()->route('portal.anmelden');
    }
}

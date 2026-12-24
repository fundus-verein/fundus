<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Kommunikation\Systemnachricht;
use App\Kommunikation\Umstellcodes;
use App\Lastschrift\Kontoaenderungen;
use App\Portal\Portalsitzung;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * „Post lieber per E-Mail? Beitrag lieber per Lastschrift?“ (Fachkonzept 15.2, 11.4, 8.2): die Seite hinter dem QR-Code auf jedem Brief. Ohne Anmeldung,
 * denn wer Briefe bekommt, hat meist keine E-Mail-Adresse beim Verein und damit keinen Portalzugang.
 *
 *   formular()            Code (aus dem QR-Code schon eingetragen), E-Mail-Adresse, Häkchen (nicht vorbelegt, 15.4)
 *   anfordern()           prüft den Code und schickt einen Bestätigungslink an die angegebene Adresse; nichts ändert sich
 *   bestaetigenZeigen()   der Link aus der Mail zeigt nur einen Knopf (Mail-Scanner rufen Links ab, M2)
 *   bestaetigen()         löst den Code ein: Adresse an die Person, allgemeine Vorgabe „E-Mail“ ab heute
 *
 * Wer den Code kennt, sieht nur einen gekürzten Namen („H. G. in Mannheim“). Alle Aufrufe mit Code sind gedrosselt.
 *
 * Ist im Browser noch jemand im Portal angemeldet und gehört der Code nicht zu dieser Person (oder fehlt er oder gilt
 * er nicht), endet die Portalsitzung: Sonst führte „Zum Mitgliederportal“ am Familien-Tablet in fremde Daten
 * (27.11.2026). Wer den eigenen Brief scannt, bleibt angemeldet.
 */
final class EmailStattBrief
{
    /** Stunden, die der Bestätigungslink gilt: Schutzregel, darum fest (5.12), wie bei der E-Mail-Änderung im Portal */
    public const int LINK_STUNDEN = 24;

    public function __construct(
        private readonly Umstellcodes $codes,
        private readonly Kontoaenderungen $konto,
        private readonly Portalsitzung $sitzung,
    ) {}

    public function formular(Request $request, ?string $code = null): View
    {
        $treffer = $code === null ? null : $this->codes->finden($code);
        if ($this->sitzung->angemeldet() !== null && ($treffer === null || (int) $treffer->partner_id !== $this->sitzung->partner())) {
            $this->sitzung->sicherheitshalberAbmelden($request);
        }
        // Je Sitzung einmal; gemerkt wird nur, dass gezählt wurde, nicht welcher Code
        if ($treffer !== null && $request->isMethod('GET') && ! $request->session()->has('code_aufruf_gezaehlt')) {
            $this->codes->aufrufZaehlen();
            $request->session()->put('code_aufruf_gezaehlt', true);
        }

        return view('portal.email-statt-brief', [
            'code' => $code === null ? '' : Umstellcodes::lesbar(Umstellcodes::normalisiert($code)),
            'kurzname' => $treffer === null ? null : $this->codes->kurzname((int) $treffer->partner_id),
            'ungueltig' => $code !== null && $treffer === null,
            // Nur, was für diese Person passt; ohne gültigen Code fragt die Seite zuerst nach ihm (25.11.2026)
            'angebot' => $treffer === null ? null : $this->codes->angebot((int) $treffer->partner_id, now()->toDateString()),
            'wortlaut' => $this->konto->moeglich(now()->toDateString()) ? $this->konto->wortlaut(now()->toDateString()) : '',
        ]);
    }

    public function anfordern(Request $request, Systemnachricht $nachricht): RedirectResponse
    {
        $daten = $request->validate([
            'code' => ['required', 'string', 'max:30'],
            'auswahl' => ['nullable', 'in:1'],
            'einverstanden' => [$request->has('auswahl') ? 'required_without:mandat' : 'nullable', 'nullable', 'in:1'],
            'email' => ['required_with:einverstanden', 'nullable', 'string', 'max:254', 'email:rfc'],
            'mandat' => ['nullable', 'in:1'],
            'iban' => ['required_with:mandat', 'nullable', 'string', 'max:42'],
            'kontoinhaber' => ['nullable', 'string', 'max:70'],
        ], [
            'code.required' => 'Bitte den Code aus Ihrem Brief eingeben.',
            'email.*' => 'Bitte eine gültige E-Mail-Adresse angeben.',
            'einverstanden.*' => 'Bitte kreuzen Sie an, was Sie möchten.',
            'iban.*' => 'Bitte die IBAN angeben.',
        ]);
        $treffer = $this->codes->finden($daten['code']);
        if ($treffer === null) {
            return back()->withInput($request->except('iban'))->withErrors(['code' => 'Diesen Code kennen wir nicht, oder er ist abgelaufen oder schon benutzt. Bitte prüfen Sie die Eingabe.']);
        }

        $mandat = isset($daten['mandat']);
        if (! $mandat && ! isset($daten['einverstanden'])) {
            return redirect()->route('portal.email-statt-brief', ['code' => Umstellcodes::lesbar(Umstellcodes::normalisiert($daten['code']))]);
        }
        if ($mandat) {
            try {
                $this->konto->mitCodeBeantragen((int) $treffer->id, (int) $treffer->partner_id, ['iban' => (string) $daten['iban'], 'kontoinhaber' => $daten['kontoinhaber'] ?? null]);
            } catch (\DomainException $e) {
                return back()->withInput($request->except('iban'))->withErrors(['iban' => $e->getMessage()]);
            }
        }
        if (! isset($daten['einverstanden'])) {
            return redirect()->route('portal.gesendet')->with('art', 'mandat');
        }

        $email = Str::lower(trim((string) $daten['email']));
        $link = URL::temporarySignedRoute('portal.email-statt-brief.bestaetigen', now()->addHours(self::LINK_STUNDEN),
            ['code' => (int) $treffer->id, 'email' => $email]);
        $nachricht->eilig($email, 'Bitte bestätigen Sie: Post per E-Mail', 'portal.mail.email-statt-brief',
            ['link' => $link, 'stunden' => self::LINK_STUNDEN], (int) $treffer->partner_id);

        return redirect()->route('portal.gesendet')->with('art', $mandat ? 'email-und-mandat' : 'email-statt-brief');
    }

    public function bestaetigenZeigen(): View
    {
        return view('portal.link-bestaetigen', [
            'titel' => 'Post per E-Mail bestätigen',
            'text' => 'Mit dem Knopf bekommen Sie Post vom Verein ab heute per E-Mail an diese Adresse. Der Link gilt nur einmal.',
            'knopf' => 'Ja, Post per E-Mail',
        ]);
    }

    /** Knopf der Bestätigungsseite; Signatur und Ablauf hat die Middleware schon geprüft. */
    public function bestaetigen(Request $request): View
    {
        $email = (string) $request->query('email');
        try {
            $this->codes->einloesen((int) $request->query('code'), $email);
        } catch (\DomainException $e) {
            return view('portal.email-statt-brief-fertig', ['fehler' => $e->getMessage(), 'email' => null]);
        }

        return view('portal.email-statt-brief-fertig', ['fehler' => null, 'email' => $email]);
    }
}

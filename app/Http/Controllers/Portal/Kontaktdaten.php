<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Adressen\Abgleichergebnis;
use App\Adressen\Adressverzeichnis;
use App\Adressen\Pruefergebnis;
use App\Lastschrift\Kontoaenderungen;
use App\Models\User;
use App\Portal\EigeneEmail;
use App\Portal\EigeneKontaktdaten;
use App\Portal\EigeneMerkmale;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Portal › Meine Kontaktdaten (Fachkonzept 15.2): Anschrift ändern, jeweils mit „Ab wann gilt das?“, und die
 * E-Mail-Adresse ändern, die erst nach Bestätigung per Link an die neue Adresse gilt.
 *
 * Die Anschrift geht durch die Adressprüfung (18.7). Passt die Eingabe nicht zum Kartenauszug, zeigt die Seite
 * die Vorschläge und fragt, was gelten soll; das Mitglied entscheidet immer selbst. Die Vorschläge werden dabei
 * serverseitig neu geholt, nie aus der Anfrage übernommen.
 *
 * Schon beim Tippen schlägt das Suchfeld „Anschrift suchen“ Anschriften vor (adressvorschlaege(), 27.11.2026). Das Portal hat kein Livewire; darum fragt ein kleines eigenes
 * Skript (resources/js/portal.js) diese Route. Das Adressverzeichnis fragt nur der Server (18.7).
 */
final class Kontaktdaten
{
    public function __construct(
        private readonly EigeneKontaktdaten $kontakt,
        private readonly EigeneEmail $email,
        private readonly Kontoaenderungen $konto,
        private readonly EigeneMerkmale $merkmale,
    ) {}

    public function __invoke(): View
    {
        return $this->seite($this->partner());
    }

    public function anschriftSpeichern(Request $request): View|RedirectResponse
    {
        $partner = $this->partner();
        $daten = $request->validate([
            'anschrift_id' => ['nullable', 'integer'],
            'strasse' => ['required', 'string', 'max:120'],
            'hausnummer' => ['required', 'string', 'max:20'],
            'adresszusatz' => ['nullable', 'string', 'max:120'],
            'plz' => ['required', 'string', 'max:10'],
            'ort' => ['required', 'string', 'max:100'],
            'land' => ['nullable', 'string', 'size:2', 'alpha'],
            'ab' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'entscheidung' => ['nullable', 'string', 'regex:/^(eingabe|vorschlag-\d)$/'],
        ], [
            'strasse.required' => 'Bitte die Straße angeben.',
            'hausnummer.required' => 'Bitte die Hausnummer angeben.',
            'plz.required' => 'Bitte die Postleitzahl angeben.',
            'ort.required' => 'Bitte den Ort angeben.',
            'land.*' => 'Bitte das Land als Kürzel mit zwei Buchstaben angeben, zum Beispiel DE.',
            'ab.*' => 'Eine Änderung gilt frühestens ab heute.',
        ]);
        $anschriftId = filled($daten['anschrift_id'] ?? null) ? (int) $daten['anschrift_id'] : null;
        $werte = array_intersect_key($daten, array_flip(EigeneKontaktdaten::ANSCHRIFTSFELDER));
        $heute = now()->toDateString();

        $ergebnis = $this->kontakt->pruefen($werte, $heute);
        $entscheidung = $daten['entscheidung'] ?? null;
        $pruefung = $ergebnis?->ergebnis->bezeichnung();

        if ($entscheidung === null && $ergebnis !== null && $ergebnis->ergebnis !== Abgleichergebnis::Bestaetigt) {
            // Noch nichts geschrieben: erst fragen, was gelten soll
            return $this->seite($partner, $ergebnis, $daten);
        }
        if (is_string($entscheidung) && str_starts_with($entscheidung, 'vorschlag-')) {
            $vorschlag = $ergebnis?->vorschlaege[(int) substr($entscheidung, 10)] ?? null;
            if ($vorschlag === null) {
                return back()->withInput()->withErrors(['strasse' => 'Der Vorschlag gilt nicht mehr. Bitte noch einmal prüfen.']);
            }
            $werte = [...$werte, ...array_intersect_key($vorschlag->felder(), array_flip(['strasse', 'plz', 'ort']))];
            $pruefung = ($pruefung ?? 'nicht geprüft').', Vorschlag übernommen';
        } elseif ($entscheidung === 'eingabe') {
            $pruefung = ($pruefung ?? 'nicht geprüft').', Eingabe bestätigt';
        }

        try {
            $this->kontakt->anschriftAendern($partner, $anschriftId, $werte, $daten['ab'], $pruefung);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['strasse' => $e->getMessage()]);
        }

        return redirect()->route('portal.kontaktdaten')->with('status', 'Ihre Anschrift ist geändert. Wir haben Ihnen eine Bestätigung per E-Mail geschickt.');
    }

    /**
     * Vorschläge zu einer angefangenen Eingabe, als JSON für das Suchfeld. Ohne eingeschaltete Adressprüfung oder
     * geladenes Verzeichnis eine leere Liste: Frei eingeben geht immer. Der Suchtext wird nirgends gespeichert.
     */
    public function adressvorschlaege(Request $request, Adressverzeichnis $verzeichnis): JsonResponse
    {
        $this->partner();
        $suche = mb_substr(trim((string) $request->query('suche', '')), 0, 200);
        $heute = now()->toDateString();
        $liste = ! $verzeichnis->bereit($heute) ? [] : array_map(
            fn ($karte): array => ['text' => $karte->text(), 'felder' => $karte->felder()],
            $verzeichnis->vorschlaege($suche, $heute),
        );

        // Anschriften gehören in keinen Zwischenspeicher (Browser, Proxy)
        return response()->json($liste)->header('Cache-Control', 'no-store');
    }

    public function emailAnfordern(Request $request): RedirectResponse
    {
        $partner = $this->partner();
        $daten = $request->validate(
            ['neue_email' => ['required', 'string', 'max:254', 'email:rfc']],
            ['neue_email.*' => 'Bitte eine gültige E-Mail-Adresse angeben.'],
        );
        try {
            $this->email->anfordern($this->user(), $partner, $daten['neue_email']);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['neue_email' => $e->getMessage()]);
        }

        // Immer dieselbe Antwort, auch wenn die Adresse schon zu einem anderen Zugang gehört
        return redirect()->route('portal.kontaktdaten')->with('status',
            'Wir haben einen Bestätigungslink an die neue Adresse geschickt (falls sie nutzbar ist). Bis Sie ihn öffnen, gilt Ihre bisherige Adresse.');
    }

    /**
     * Neue Bankverbindung mit neuem Online-Mandat. Je nach Vereinsparameter prüft die Verwaltung den Antrag zuerst
     * (Freigabe „Bankverbindung aus dem Portal“) oder Fundus übernimmt ihn sofort.
     */
    public function bankSpeichern(Request $request): RedirectResponse
    {
        $partner = $this->partner();
        $daten = $request->validate([
            'kontoinhaber' => ['nullable', 'string', 'max:70'],
            'iban' => ['required', 'string', 'max:42'],
            'bic' => ['nullable', 'string', 'max:11'],
            'ab' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'mandat_bestaetigung' => ['accepted'],
        ], [
            'iban.required' => 'Bitte die IBAN angeben.',
            'ab.*' => 'Eine Änderung gilt frühestens ab heute.',
            'mandat_bestaetigung.accepted' => 'Bitte bestätigen Sie den Text des Lastschriftmandats, wenn Sie die Bankverbindung ändern möchten.',
        ]);

        try {
            // Ausdrücklich in der Form, die der Dienst erwartet (Larastan 3.16 kennt die Form aus validate() nicht mehr)
            $eingabe = ['kontoinhaber' => $daten['kontoinhaber'] ?? null, 'iban' => (string) $daten['iban'], 'bic' => $daten['bic'] ?? null];
            $id = $this->konto->beantragen($this->user(), $partner, $eingabe, (string) $daten['ab']);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['iban' => $e->getMessage()]);
        }

        return redirect()->route('portal.kontaktdaten')->with('status', $this->konto->istOffen($id)
            ? 'Danke, Ihr Antrag ist eingegangen. Der Verein prüft ihn und meldet sich bei Ihnen; bis dahin gilt Ihre bisherige Bankverbindung.'
            : 'Ihre neue Bankverbindung ist eingetragen und das Lastschriftmandat erteilt. Wir haben Ihnen eine Bestätigung per E-Mail geschickt.');
    }

    /** Der Link aus der Bestätigungsmail zeigt nur einen Knopf; Mail-Scanner sollen ihn nicht verbrauchen (M2). */
    public function emailBestaetigenZeigen(): View
    {
        return view('portal.link-bestaetigen', [
            'titel' => 'Neue E-Mail-Adresse bestätigen',
            'text' => 'Mit dem Knopf gilt Ihre neue E-Mail-Adresse ab heute; damit melden Sie sich künftig an.',
            'knopf' => 'Adresse bestätigen',
        ]);
    }

    /** Knopf der Bestätigungsseite; die Signatur hat die Middleware schon geprüft. */
    public function emailBestaetigen(Request $request): RedirectResponse
    {
        $partner = $this->partner();
        $user = $this->user();
        if ((int) $request->query('konto') !== (int) $user->id) {
            return redirect()->route('portal.kontaktdaten')->withErrors(['neue_email' => 'Dieser Link gehört zu einem anderen Zugang. Bitte melden Sie sich mit dem richtigen Zugang an.']);
        }

        try {
            $this->email->bestaetigen($user, $partner, (string) $request->query('signature'), (string) $request->query('von'), (string) $request->query('neu'));
        } catch (\DomainException $e) {
            return redirect()->route('portal.kontaktdaten')->withErrors(['neue_email' => $e->getMessage()]);
        }

        return redirect()->route('portal.kontaktdaten')->with('status', 'Ihre neue E-Mail-Adresse gilt jetzt. Damit melden Sie sich künftig an.');
    }

    /** @param  array<string, mixed>|null  $abfrage  die geprüften Angaben bei der Rückfrage zur Adressprüfung */
    private function seite(int $partner, ?Pruefergebnis $pruefung = null, ?array $abfrage = null): View
    {
        $heute = now()->toDateString();

        return view('portal.kontaktdaten', [
            'anschriften' => $this->kontakt->anschriften($partner, $heute),
            'pruefung' => $pruefung,
            'abfrage' => $abfrage,
            'bank' => $this->konto->stand($partner),
            'bankMoeglich' => $this->konto->moeglich($heute),
            'wortlaut' => $this->konto->wortlaut($heute),
            'email' => $this->email->aktuelle($partner, $this->user()->email),
            'emailNurVerwaltung' => $this->email->istVerwaltungskonto($this->user()),
            'quelle' => Adressverzeichnis::QUELLE,
            'adresssuche' => app(Adressverzeichnis::class)->bereit($heute),
            'heute' => $heute,
        ]);
    }

    private function partner(): int
    {
        return $this->merkmale->partnerDesKontos((int) $this->user()->id) ?? abort(403);
    }

    private function user(): User
    {
        $user = Auth::guard('portal')->user();

        return $user instanceof User ? $user : abort(403);
    }
}

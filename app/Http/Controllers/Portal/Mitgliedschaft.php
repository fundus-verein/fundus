<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Datenschutz\PersoenlicherExport;
use App\Http\Controllers\Formulare\Regelwerkseiten;
use App\Kassenbuch\Betrag;
use App\Kommunikation\Einwilligungen;
use App\Models\User;
use App\Portal\EigeneMerkmale;
use App\Portal\EigeneMitgliedschaft;
use App\Regelwerke\Regelwerke;
use App\Support\Anzeige;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Portal › Meine Mitgliedschaft (Fachkonzept 15.2). Die Person kommt über ihr Konto, nie über eine Nummer aus der Anfrage. */
final class Mitgliedschaft
{
    public function __construct(
        private readonly EigeneMitgliedschaft $eigene,
        private readonly EigeneMerkmale $merkmale,
        private readonly Einwilligungen $einwilligungen,
    ) {}

    public function __invoke(): View
    {
        $partner = $this->partner();
        $heute = now()->toDateString();

        return view('portal.mitgliedschaft', [
            'mitgliedschaft' => $this->eigene->mitgliedschaft($partner), 'austritt' => $this->eigene->austrittBei($heute),
            'beitraege' => $this->eigene->beitraege($partner), 'beitragAb' => $this->eigene->naechsterBeitragszeitraum(),
            'einwilligungen' => $this->einwilligungen->fuerPartner($partner, $heute), 'name' => $this->eigene->name($partner), 'heute' => $heute,
            'regelwerke' => array_values(array_filter(app(Regelwerke::class)->liste($heute), fn (\stdClass $r): bool => $r->oeffentlich && $r->nummer !== null)),
            'beimBeitritt' => $this->beimBeitritt($partner),
        ]);
    }

    /** Wortlaut: öffentliche Regelwerke und die, die beim eigenen Beitritt galten (12.5) */
    public function regelwerk(int $fassung): StreamedResponse
    {
        $oeffentlich = DB::table('regelwerk_fassung as f')->join('regelwerk as r', 'r.id', '=', 'f.regelwerk_id')->where('f.id', $fassung)->whereNotNull('f.gilt_ab')->where('r.oeffentlich', true)->exists();
        abort_unless($oeffentlich || in_array($fassung, array_map(fn (\stdClass $r): int => (int) $r->id, $this->beimBeitritt($this->partner())), true), 404);

        return Regelwerkseiten::pdf($fassung);
    }

    /** @return list<\stdClass> */
    private function beimBeitritt(int $partner): array
    {
        $liste = [];
        foreach (DB::table('mitgliedschaft')->where('partner_id', $partner)->orderBy('id')->pluck('id') as $id) {
            array_push($liste, ...app(Regelwerke::class)->grundlagen('mitgliedschaft_id', (int) $id));
        }

        return $liste;
    }

    public function kuendigen(Request $request): RedirectResponse
    {
        $request->validate(['bestaetigt' => ['accepted']], ['bestaetigt.accepted' => 'Bitte bestätigen Sie, dass Sie kündigen möchten.']);

        return $this->versuchen(fn (): string => 'Ihre Kündigung ist eingegangen. Sie sind Mitglied bis einschließlich '.Anzeige::datum($this->eigene->kuendigen($this->user(), $this->partner())).'.');
    }

    public function beitrag(Request $request): RedirectResponse
    {
        $daten = $request->validate(['vereinbarung' => ['required', 'integer'], 'betrag' => ['required', 'string', 'max:12']]);
        $text = trim((string) $daten['betrag']);
        $text = str_contains($text, ',') ? str_replace(['.', ','], ['', '.'], $text) : $text;

        return $this->versuchen(function () use ($daten, $text): string {
            try {
                $betrag = Betrag::pruefen($text);
            } catch (\InvalidArgumentException) {
                throw new \DomainException('Bitte den Betrag wie 24,00 angeben.');
            }
            $this->eigene->beitragAendern($this->partner(), (int) $daten['vereinbarung'], $betrag);

            return 'Ihr neuer Beitrag gilt ab '.Anzeige::datum($this->eigene->naechsterBeitragszeitraum()).'.';
        });
    }

    public function einwilligung(Request $request): RedirectResponse
    {
        $daten = $request->validate(['zweck' => ['required', 'string', 'max:60'], 'aktion' => ['required', 'in:erteilen,widerrufen']]);

        return $this->versuchen(function () use ($daten): string {
            if ($daten['aktion'] === 'widerrufen') {
                $this->eigene->widerrufen($this->partner(), (string) $daten['zweck']);

                return 'Ihr Widerruf gilt ab sofort.';
            }

            return $this->eigene->einwilligen($this->user(), $this->partner(), (string) $daten['zweck'])
                ? 'Wir haben Ihnen eine E-Mail geschickt. Ihre Einwilligung gilt erst, wenn Sie den Link darin bestätigen.' : 'Danke, Ihre Einwilligung ist gespeichert.';
        });
    }

    /** Der Link aus der Mail zeigt nur einen Knopf; Mail-Scanner sollen nichts bestätigen (M2). */
    public function einwilligungZeigen(): View
    {
        return view('portal.link-bestaetigen', ['titel' => 'Einwilligung bestätigen', 'text' => 'Mit dem Knopf gilt Ihre Einwilligung ab heute.', 'knopf' => 'Einwilligung bestätigen']);
    }

    public function einwilligungBestaetigen(Request $request): RedirectResponse
    {
        if ((int) $request->query('konto') !== (int) $this->user()->id) {
            return redirect()->route('portal.mitgliedschaft')->withErrors(['mitgliedschaft' => 'Dieser Link gehört zu einem anderen Zugang.']);
        }

        return $this->versuchen(function () use ($request): string {
            $this->eigene->einwilligungBestaetigen($this->partner(), (string) $request->query('zweck'));

            return 'Danke, Ihre Einwilligung ist bestätigt.';
        });
    }

    public function bescheinigung(): Response|RedirectResponse
    {
        try {
            return response($this->eigene->bescheinigung($this->partner()), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="mitgliedsbescheinigung.pdf"', 'Cache-Control' => 'no-store']);
        } catch (\DomainException $e) {
            return redirect()->route('portal.mitgliedschaft')->withErrors(['mitgliedschaft' => $e->getMessage()]);
        }
    }

    public function export(PersoenlicherExport $export): BinaryFileResponse
    {
        return response()->download($export->zip($this->partner(), (int) $this->user()->id), 'meine-daten.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store'])->deleteFileAfterSend();
    }

    public function name(Request $request): RedirectResponse
    {
        $daten = $request->validate(['vorname' => ['required', 'string', 'max:100'], 'nachname' => ['required', 'string', 'max:100'],
            'ab' => ['required', 'date_format:Y-m-d'], 'begruendung' => ['nullable', 'string', 'max:500']]);

        return $this->versuchen(function () use ($daten): string {
            $this->eigene->nameBeantragen($this->partner(), (string) $daten['vorname'], (string) $daten['nachname'], (string) $daten['ab'], $daten['begruendung'] ?? null);

            return 'Danke, der Verein prüft Ihren Antrag. Bis dahin gilt der bisherige Name.';
        });
    }

    /** @param  \Closure(): string  $schritt */
    private function versuchen(\Closure $schritt): RedirectResponse
    {
        try {
            return redirect()->route('portal.mitgliedschaft')->with('status', $schritt());
        } catch (\DomainException $e) {
            return redirect()->route('portal.mitgliedschaft')->withInput()->withErrors(['mitgliedschaft' => $e->getMessage()]);
        }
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

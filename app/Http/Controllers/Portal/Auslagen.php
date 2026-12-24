<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Auslagen\Auslagenantraege;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Geldkonten;
use App\Models\User;
use App\Portal\EigeneMerkmale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Portal › Meine Auslagen (Fachkonzept 10.13, 15.2). Die Person kommt über ihr Konto, nie über eine Nummer aus der Anfrage. */
final class Auslagen
{
    private const int ZEILEN = 5;

    /** Alle Belege eines Antrags zusammen, in MB; der Webserver nimmt höchstens 30 MB je Anfrage an (Caddyfile) */
    private const int MB_GESAMT = 25;

    public function __construct(private readonly Auslagenantraege $antraege, private readonly EigeneMerkmale $merkmale) {}

    public function __invoke(): View
    {
        abort_unless($this->antraege->aktiv(), 404);

        return view('portal.auslagen', ['antraege' => $this->antraege->liste($this->partner()), 'zeilen' => self::ZEILEN, 'mbGesamt' => self::MB_GESAMT,
            'konten' => $this->antraege->konten($this->partner())]);
    }

    public function einreichen(Request $request): RedirectResponse
    {
        abort_unless($this->antraege->aktiv(), 404);
        $daten = $request->validate([
            'art' => ['required', 'in:erstattung,verzicht'],
            'bankverbindung' => ['nullable', 'integer'],
            'iban' => ['nullable', 'string', 'max:42'],
            'kontoinhaber' => ['nullable', 'string', 'max:70'],
            'position' => ['required', 'array', 'max:'.self::ZEILEN],
            'position.*.datum' => ['nullable', 'date_format:Y-m-d'],
            'position.*.zweck' => ['nullable', 'string', 'max:300'],
            'position.*.betrag' => ['nullable', 'string', 'max:12'],
            'position.*.kilometer' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'position.*.beleg' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png'],
        ], ['position.*.beleg.*' => 'Belege bitte als PDF, JPG oder PNG mit höchstens 10 MB.']);

        try {
            $iban = null;
            // Ein schon erfasstes Konto der Person; ob es ihr gehört, prüft der Dienst
            $konto = $daten['art'] === 'erstattung' && filled($daten['bankverbindung'] ?? null) ? (int) $daten['bankverbindung'] : null;
            if ($daten['art'] === 'erstattung' && $konto === null) {
                if (blank($daten['iban'] ?? null)) {
                    throw new \DomainException('Für die Erstattung brauchen wir eine IBAN.');
                }
                $iban = Geldkonten::ibanOhneLeerzeichen((string) $daten['iban']);
                if (! Geldkonten::ibanGueltig($iban)) {
                    throw new \DomainException('Die IBAN stimmt nicht: Länge oder Prüfziffer passen nicht.');
                }
            }
            $belege = array_filter(array_column((array) $request->file('position', []), 'beleg'), fn (mixed $b): bool => $b instanceof UploadedFile);
            if (array_sum(array_map(fn (UploadedFile $b): int => (int) $b->getSize(), $belege)) > self::MB_GESAMT * 1024 * 1024) {
                throw new \DomainException('Die Belege sind zusammen größer als '.self::MB_GESAMT.' MB. Bitte auf zwei Anträge aufteilen.');
            }
            $positionen = [];
            foreach ($daten['position'] as $nr => $p) {
                $datei = $request->file("position.{$nr}.beleg");
                if (blank($p['zweck'] ?? null) && blank($p['betrag'] ?? null) && blank($p['kilometer'] ?? null) && $datei === null) {
                    continue;
                }
                $km = filled($p['kilometer'] ?? null) ? (int) $p['kilometer'] : null;
                if (blank($p['datum'] ?? null) || blank($p['zweck'] ?? null)) {
                    throw new \DomainException('Zu jeder Auslage gehören Datum und Zweck.');
                }
                $positionen[] = ['datum' => (string) $p['datum'], 'zweck' => (string) $p['zweck'], 'kilometer' => $km,
                    'betrag' => $km === null ? self::betrag((string) ($p['betrag'] ?? '')) : null,
                    'pfad' => $datei instanceof UploadedFile ? (string) $datei->getRealPath() : null,
                    'dateiname' => $datei instanceof UploadedFile ? $datei->getClientOriginalName() : null];
            }
            $this->antraege->einreichen((int) $this->user()->id, $this->partner(), (string) $daten['art'], $positionen, $iban, $daten['kontoinhaber'] ?? null,
                bankverbindungId: $konto);
        } catch (\DomainException $e) {
            return back()->withInput($request->except(['position.*.beleg']))->withErrors(['auslagen' => $e->getMessage()]);
        }

        return redirect()->route('portal.auslagen')->with('status', 'Danke, Ihre Auslagen sind eingereicht. Die Kasse prüft sie.');
    }

    /** „12,50“ oder „1.234,50“ → „12.50“ */
    private static function betrag(string $eingabe): string
    {
        $text = trim($eingabe);
        if (str_contains($text, ',')) {
            $text = str_replace(['.', ','], ['', '.'], $text);
        }
        try {
            $betrag = Betrag::pruefen($text);
        } catch (\InvalidArgumentException) {
            throw new \DomainException('Bitte den Betrag wie 12,50 angeben.');
        }
        if (Betrag::cent($betrag) <= 0) {
            throw new \DomainException('Der Betrag muss größer als 0 sein.');
        }

        return $betrag;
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

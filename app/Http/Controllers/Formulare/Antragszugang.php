<?php

declare(strict_types=1);

namespace App\Http\Controllers\Formulare;

use App\Antraege\Antragstellerzugang;
use App\Formulare\Anlagen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Antragsteller sieht seinen Antrag und reicht Unterlagen nach (Fachkonzept 13.3, 15.3). Nur mit dem Link aus der E-Mail. */
final class Antragszugang
{
    public function __construct(private readonly Antragstellerzugang $zugang) {}

    public function zeigen(string $token): View|Response
    {
        $antrag = $this->zugang->laden($token);

        return $antrag === null ? response()->view('formulare.rueckfrage-unbekannt', [], 410)
            : view('formulare.antrag', ['token' => $token, 'a' => $antrag, 'mb' => intdiv(Anlagen::MAX_BYTE, 1024 * 1024)]);
    }

    public function nachreichen(Request $request, string $token): RedirectResponse|Response
    {
        if ($this->zugang->laden($token) === null) {
            return response()->view('formulare.rueckfrage-unbekannt', [], 410);
        }
        $dateien = [];
        foreach ((array) $request->file('anlagen', []) as $datei) {
            if ($datei instanceof UploadedFile && $datei->isValid()) {
                $dateien[] = ['pfad' => (string) $datei->getRealPath(), 'name' => $datei->getClientOriginalName()];
            }
        }
        if ($dateien === []) {
            return back()->withErrors(['anlagen' => 'Bitte eine Datei wählen.']);
        }
        try {
            $this->zugang->nachreichen($token, array_slice($dateien, 0, Anlagen::MAX_ANLAGEN));
        } catch (\DomainException $e) {
            return back()->withErrors(['anlagen' => $e->getMessage()]);
        }

        return back()->with('status', 'Vielen Dank, Ihre Unterlagen sind eingegangen.');
    }

    /** Förderrichtlinie in der Fassung, nach der der Antrag entschieden wird (12.5) */
    public function richtlinie(string $token): StreamedResponse
    {
        $r = $this->zugang->laden($token)['richtlinie'] ?? abort(404);

        return Regelwerkseiten::pdf((int) $r->id);
    }
}

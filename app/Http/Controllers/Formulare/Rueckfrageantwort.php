<?php

declare(strict_types=1);

namespace App\Http\Controllers\Formulare;

use App\Antraege\Rueckfragezugang;
use App\Formulare\Anlagen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * Antwort auf eine Rückfrage zum Förderantrag (Fachkonzept 13.5, 15.3). Zugang nur mit dem Link aus der E-Mail; die
 * Seite zeigt nichts außer dieser einen Rückfrage und ihrem Antrag. Der Link bleibt beim Ansehen unverändert (GET),
 * geantwortet wird per POST.
 */
final class Rueckfrageantwort
{
    public function __construct(private readonly Rueckfragezugang $zugang) {}

    public function zeigen(string $token): View|Response
    {
        $rueckfrage = $this->zugang->laden($token);
        if ($rueckfrage === null) {
            return response()->view('formulare.rueckfrage-unbekannt', [], 410);
        }

        return view('formulare.rueckfrage', [
            'token' => $token,
            'r' => $rueckfrage,
            'hoechstens' => ['anzahl' => Anlagen::MAX_ANLAGEN, 'mb' => intdiv(Anlagen::MAX_BYTE, 1024 * 1024)],
        ]);
    }

    public function antworten(Request $request, string $token): RedirectResponse|Response
    {
        if ($this->zugang->laden($token) === null) {
            return response()->view('formulare.rueckfrage-unbekannt', [], 410);
        }
        $geprueft = $request->validate(['antwort' => ['required', 'string', 'max:5000']], [
            'antwort.required' => 'Bitte schreiben Sie eine Antwort.', 'antwort.max' => 'Die Antwort ist zu lang (höchstens 5000 Zeichen).',
        ]);

        $dateien = [];
        foreach ((array) $request->file('anlagen', []) as $datei) {
            if (! $datei instanceof UploadedFile) {
                continue;
            }
            if (! $datei->isValid()) {
                return back()->withInput()->withErrors(['anlagen' => 'Die Datei „'.$datei->getClientOriginalName().'“ ließ sich nicht hochladen (zu groß?).']);
            }
            $dateien[] = ['pfad' => (string) $datei->getRealPath(), 'name' => $datei->getClientOriginalName()];
        }

        try {
            $this->zugang->antworten($token, (string) $geprueft['antwort'], $dateien);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['antwort' => $e->getMessage()]);
        }

        return redirect()->route('formulare.rueckfrage', ['token' => $token])->with('beantwortet', true);
    }
}

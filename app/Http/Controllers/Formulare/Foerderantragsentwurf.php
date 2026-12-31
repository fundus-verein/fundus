<?php

declare(strict_types=1);

namespace App\Http\Controllers\Formulare;

use App\Antraege\Antragsarten;
use App\Formulare\Anlagen;
use App\Formulare\Foerderantragsentwuerfe;
use App\Formulare\Foerderantragsformular;
use App\Formulare\Formulareingaenge;
use App\Regelwerke\Formularfassungen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\View\View;

/**
 * Entwurf des Förderantrags weiterbearbeiten, Anlagen hochladen und einreichen (Fachkonzept 13.3).
 *
 * Der Zugang ist der Link aus der E-Mail (48 Zeichen, nur sein Hash steht in der Datenbank). Wer ihn hat, hat die
 * Adresse bestätigt; deshalb geht das Einreichen ohne zweiten Bestätigungslink. Die Seite zeigt nichts anderes als
 * den Entwurf zu diesem Link: Ein Antragsteller sieht nur seine eigenen Angaben (15.3).
 */
final class Foerderantragsentwurf
{
    public function __construct(private readonly Foerderantragsentwuerfe $entwuerfe, private readonly Formulareingaenge $eingaenge) {}

    public function zeigen(string $token): View|Response
    {
        abort_unless($this->eingaenge->offen(Foerderantragsformular::ART), 404);
        $entwurf = $this->entwuerfe->laden($token);
        if ($entwurf === null) {
            return response()->view('formulare.entwurf-abgelaufen', [], 410);
        }

        return view('formulare.foerderantrag-entwurf', [
            'token' => $token,
            'entwurf' => $entwurf,
            'angaben' => $entwurf['angaben'],
            'antragsarten' => app(Antragsarten::class)->auswahl(now()->toDateString()),
            'hoechstens' => ['anzahl' => Anlagen::MAX_ANLAGEN, 'mb' => intdiv(Anlagen::MAX_BYTE, 1024 * 1024)],
        ]);
    }

    /** Speichern, Anlagen hochladen oder entfernen, einreichen: je nach Knopf („aktion“). */
    public function speichern(Request $request, string $token): RedirectResponse|Response
    {
        abort_unless($this->eingaenge->offen(Foerderantragsformular::ART), 404);
        $entwurf = $this->entwuerfe->laden($token);
        if ($entwurf === null) {
            return response()->view('formulare.entwurf-abgelaufen', [], 410);
        }

        $aktion = (string) $request->input('aktion', 'speichern');
        $einreichen = $aktion === 'einreichen';
        $stichtag = now()->toDateString();
        // Die bestätigte Adresse kommt vom Entwurf, nicht aus dem Formular
        $request->merge([...Foerderantragsformular::vorbereiten($request->input()), 'email' => $entwurf['email']]);
        $geprueft = $request->validate(
            $einreichen ? Foerderantragsformular::regeln($stichtag) : Foerderantragsformular::entwurfRegeln($stichtag),
            Foerderantragsformular::meldungen(),
        );
        if ($einreichen) {
            app(Formularfassungen::class)->erklaerungPruefen(Foerderantragsformular::ART, $request->all());
        }
        $this->entwuerfe->aendern($token, Foerderantragsformular::angaben($geprueft));

        $fehler = [];
        foreach ((array) $request->file('anlagen', []) as $datei) {
            if (! $datei instanceof UploadedFile) {
                continue;
            }
            if (! $datei->isValid()) {
                $fehler[] = 'Die Datei „'.$datei->getClientOriginalName().'“ ließ sich nicht hochladen (zu groß?).';

                continue;
            }
            try {
                $this->entwuerfe->anlageHinzufuegen($token, (string) $datei->getRealPath(), $datei->getClientOriginalName());
            } catch (\DomainException $e) {
                $fehler[] = $e->getMessage();
            }
        }
        if (str_starts_with($aktion, 'entfernen_')) {
            try {
                $this->entwuerfe->anlageEntfernen($token, (int) substr($aktion, strlen('entfernen_')));
            } catch (\DomainException $e) {
                $fehler[] = $e->getMessage();
            }
        }

        if ($einreichen && $fehler === []) {
            $this->entwuerfe->einreichen($token);

            return redirect()->route('formulare.eingereicht');
        }
        if ($fehler !== []) {
            return redirect()->route('formulare.entwurf', ['token' => $token])->withErrors(['anlagen' => $fehler]);
        }

        return redirect()->route('formulare.entwurf', ['token' => $token])->with('gespeichert', true);
    }
}

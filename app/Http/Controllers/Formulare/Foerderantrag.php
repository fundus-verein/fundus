<?php

declare(strict_types=1);

namespace App\Http\Controllers\Formulare;

use App\Antraege\Antragsarten;
use App\Formulare\Foerderantragsentwuerfe;
use App\Formulare\Foerderantragsformular;
use App\Formulare\Formulareingaenge;
use App\Formulare\Formularschutz;
use App\Regelwerke\Formularfassungen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Öffentliches Formular „Förderantrag“ (Fachkonzept 13.3, 15.1). */
final class Foerderantrag
{
    public function __construct(private readonly Formulareingaenge $eingaenge, private readonly Foerderantragsentwuerfe $entwuerfe) {}

    public function formular(): View
    {
        abort_unless($this->eingaenge->offen(Foerderantragsformular::ART), 404);

        return view('formulare.foerderantrag', [
            'antragsarten' => app(Antragsarten::class)->auswahl(now()->toDateString()),
            'zeitstempel' => Formularschutz::zeitstempel(),
        ]);
    }

    public function absenden(Request $request): RedirectResponse
    {
        abort_unless($this->eingaenge->offen(Foerderantragsformular::ART), 404);

        // Automaten bekommen dieselbe Antwort wie Menschen, aber es passiert nichts (Formularschutz)
        if (Formularschutz::istAutomat($request)) {
            return redirect()->route('formulare.gesendet');
        }
        Formularschutz::zeitPruefen($request);

        $request->merge(Foerderantragsformular::vorbereiten($request->input()));

        // „Als Entwurf speichern“ (13.3): nur die Adresse ist Pflicht; der Link kommt per Mail, Anlagen folgen dort
        if ($request->input('aktion') === 'entwurf') {
            $geprueft = $request->validate(Foerderantragsformular::entwurfRegeln(now()->toDateString()), Foerderantragsformular::meldungen());
            $this->entwuerfe->anlegen((string) $geprueft['email'], Foerderantragsformular::angaben($geprueft));

            // Dieselbe Antwort, auch wenn die Grenze erreicht ist (wie beim Bestätigungslink)
            return redirect()->route('formulare.entwurf-gesendet');
        }

        $geprueft = $request->validate(Foerderantragsformular::regeln(now()->toDateString()), Foerderantragsformular::meldungen());
        app(Formularfassungen::class)->erklaerungPruefen(Foerderantragsformular::ART, $request->all());
        $this->eingaenge->einreichen(
            Foerderantragsformular::ART, (string) $geprueft['email'], Foerderantragsformular::angaben($geprueft), Foerderantragsformular::FASSUNG,
        );

        // Immer dieselbe Antwort, auch wenn die Grenze je Adresse erreicht ist: Niemand soll erfahren, was gespeichert ist
        return redirect()->route('formulare.gesendet');
    }
}

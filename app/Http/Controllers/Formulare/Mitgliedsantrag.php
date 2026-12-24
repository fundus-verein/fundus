<?php

declare(strict_types=1);

namespace App\Http\Controllers\Formulare;

use App\Formulare\Formulareingaenge;
use App\Formulare\Formularschutz;
use App\Formulare\Mitgliedsantragsformular;
use App\Lastschrift\Mandatstext;
use App\Regelwerke\Formularfassungen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Öffentliches Formular „Mitgliedsantrag“ mit wählbarem Beitrag und SEPA-Mandat (Fachkonzept 15.1, 8.1). */
final class Mitgliedsantrag
{
    public function __construct(
        private readonly Formulareingaenge $eingaenge,
        private readonly Mitgliedsantragsformular $formular,
        private readonly Mandatstext $mandatstext,
    ) {}

    public function formular(): View
    {
        abort_unless($this->eingaenge->offen(Mitgliedsantragsformular::ART), 404);
        $heute = now()->toDateString();

        return view('formulare.mitgliedsantrag', [
            'arten' => $this->formular->arten($heute),
            'mandatMoeglich' => $this->mandatstext->verfuegbar($heute),
            'mandatstext' => $this->mandatstext->verfuegbar($heute) ? $this->mandatstext->text($heute) : '',
            'zeitstempel' => Formularschutz::zeitstempel(),
        ]);
    }

    public function absenden(Request $request): RedirectResponse
    {
        abort_unless($this->eingaenge->offen(Mitgliedsantragsformular::ART), 404);

        // Automaten bekommen dieselbe Antwort wie Menschen, aber es passiert nichts (Formularschutz)
        if (Formularschutz::istAutomat($request)) {
            return redirect()->route('formulare.gesendet');
        }
        Formularschutz::zeitPruefen($request);

        $heute = now()->toDateString();
        $eingabe = Mitgliedsantragsformular::vorbereiten($request->all());
        $pruefer = $this->formular->pruefer($eingabe, $heute);
        if ($pruefer->fails()) {
            // Die Bankdaten werden bei einem Fehler nicht in die Sitzung gelegt (bootstrap/app.php, dontFlash): Man tippt sie neu ein
            throw new ValidationException($pruefer)->redirectTo(route('formulare.mitgliedsantrag'));
        }

        app(Formularfassungen::class)->erklaerungPruefen(Mitgliedsantragsformular::ART, $request->all());
        $this->eingaenge->einreichen(
            Mitgliedsantragsformular::ART, (string) $eingabe['email'], $this->formular->angaben($pruefer->validated(), $heute), Mitgliedsantragsformular::FASSUNG,
        );

        // Immer dieselbe Antwort, auch wenn die Grenze je Adresse erreicht ist
        return redirect()->route('formulare.gesendet');
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Formulare;

use App\Formulare\Anfrageformulare;
use App\Formulare\Formulareingaenge;
use App\Formulare\Formularschutz;
use App\Regelwerke\Formularfassungen;
use App\Support\Protokoll\Quelle;
use App\Veranstaltungen\Anmeldungen;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Öffentliche Formulare Kontakt, Spende und Veranstaltungsanmeldung (Fachkonzept 15.1, 14.2). */
final class Anfrage
{
    public function __construct(private readonly Formulareingaenge $eingaenge, private readonly Anfrageformulare $formulare) {}

    public function formular(Request $request): View
    {
        [$art, $veranstaltung] = self::weg($request);

        return view('formulare.anfrage', [
            'art' => $art,
            'veranstaltung' => $this->pruefen($art, $veranstaltung),
            'zeitstempel' => Formularschutz::zeitstempel(),
        ]);
    }

    public function absenden(Request $request): RedirectResponse
    {
        [$art, $veranstaltung] = self::weg($request);
        $this->pruefen($art, $veranstaltung);
        // Automaten bekommen dieselbe Antwort wie Menschen, aber es passiert nichts (Formularschutz)
        if (Formularschutz::istAutomat($request)) {
            return redirect()->route('formulare.gesendet');
        }
        Formularschutz::zeitPruefen($request);
        $pruefer = Anfrageformulare::pruefer($art, Anfrageformulare::vorbereiten($request->all()));
        if ($pruefer->fails()) {
            throw new ValidationException($pruefer)->redirectTo(self::adresse($art, $veranstaltung));
        }
        app(Formularfassungen::class)->erklaerungPruefen($art, $request->all());
        $angaben = Anfrageformulare::angaben($pruefer->validated());
        if ($veranstaltung !== null) {
            $angaben['veranstaltung_id'] = (string) $veranstaltung;
        }
        $this->eingaenge->einreichen($art, $angaben['email'], $angaben, Anfrageformulare::FASSUNG);

        return redirect()->route('formulare.gesendet');
    }

    /** Abmelden mit dem Link aus der Mail: GET zeigt nur den Knopf (Virenscanner rufen Links ab) */
    public function abmeldenZeigen(int $anmeldung): View
    {
        return view('formulare.abmelden', ['veranstaltung' => DB::table('veranstaltung_anmeldung as a')->join('veranstaltung as v', 'v.id', '=', 'a.veranstaltung_id')->where('a.id', $anmeldung)->first(['v.bezeichnung', 'v.beginn']) ?? abort(404), 'erledigt' => null]);
    }

    public function abmelden(int $anmeldung): View
    {
        $v = DB::table('veranstaltung_anmeldung as a')->join('veranstaltung as v', 'v.id', '=', 'a.veranstaltung_id')->where('a.id', $anmeldung)->first(['v.bezeichnung', 'v.beginn']) ?? abort(404);
        try {
            app(Anmeldungen::class)->abmelden($anmeldung, quelle: Quelle::Formular);
            $text = 'Sie sind abgemeldet. Danke, dass Sie Bescheid geben.';
        } catch (\DomainException) {
            $text = 'Diese Anmeldung ist schon abgemeldet oder abgeschlossen.';
        }

        return view('formulare.abmelden', ['veranstaltung' => $v, 'erledigt' => $text]);
    }

    private function pruefen(string $art, ?int $veranstaltung): ?\stdClass
    {
        abort_unless($this->eingaenge->offen($art), 404);

        return $art === Anfrageformulare::VERANSTALTUNG ? ($this->formulare->veranstaltung((int) $veranstaltung) ?? abort(404)) : null;
    }

    /** @return array{0: string, 1: ?int} Art aus der Route, dazu die Nummer der Veranstaltung */
    private static function weg(Request $request): array
    {
        $veranstaltung = $request->route('veranstaltung');

        return [(string) $request->route()?->defaults['art'], $veranstaltung === null ? null : (int) $veranstaltung];
    }

    private static function adresse(string $art, ?int $veranstaltung): string
    {
        return $art === Anfrageformulare::VERANSTALTUNG ? route('formulare.veranstaltung', ['veranstaltung' => $veranstaltung]) : route('formulare.'.$art);
    }
}

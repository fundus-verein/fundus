<?php

declare(strict_types=1);

namespace App\Http\Controllers\Formulare;

use App\Formulare\Anfrageformulare;
use App\Formulare\Formulareingaenge;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Bestätigung der E-Mail-Adresse nach dem Absenden eines öffentlichen Formulars (Fachkonzept 13.3, 15.4). */
final class Bestaetigung
{
    public function __construct(private readonly Formulareingaenge $eingaenge) {}

    public function zeigen(string $token): View
    {
        return view('formulare.bestaetigen', ['token' => $token]);
    }

    public function bestaetigen(string $token): Response|View
    {
        $id = $this->eingaenge->bestaetigen($token);
        if ($id === null) {
            return response()->view('formulare.bestaetigung-abgelehnt', [], 410);
        }
        // Nach einer Spendenankündigung gleich das Konto mit GiroCode zeigen (15.1)
        $eingang = DB::table('formulareingang')->where('id', $id)->first(['art', 'angaben']);
        if ($eingang?->art === Anfrageformulare::SPENDE) {
            $a = json_decode((string) $eingang->angaben, true, 512, JSON_THROW_ON_ERROR);

            return view('formulare.spende-konto', ['betrag' => $a['betrag'], 'konto' => app(Anfrageformulare::class)->ueberweisung($a['betrag'], $a['vorname'].' '.$a['nachname'])]);
        }

        return view('formulare.bestaetigt');
    }
}

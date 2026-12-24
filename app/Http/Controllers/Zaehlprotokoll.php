<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Filament\Seiten\Kassenbuch\Kontoabgleichliste;
use App\Kassenbuch\Betrag;
use App\Kassenbuch\Kontoabgleiche;
use App\Models\Kontoabgleich;
use App\Support\Anzeige;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;

/**
 * Kassenzählprotokoll eines Kassenberichts zum Ausdrucken (Fachkonzept 10.7, 10.6): Stückelung,
 * Summe, Bestand laut Fundus, Differenz mit Erklärung und zwei Unterschriftsfelder. Unterschrieben
 * und eingescannt wird es zum Beleg der Art „Kassenzählprotokoll“.
 *
 * Die Seite zeigt nur, was schon unveränderlich in Fundus steht; sie lädt nichts von fremden
 * Servern und druckt ohne Navigation.
 */
final class Zaehlprotokoll
{
    public function __invoke(int $abgleich, Vereinsparameter $parameter): View
    {
        abort_unless(Gate::allows(Recht::KassenbuchEinzelnSehen->value), 404);
        $a = Kontoabgleich::liste()->whereKey($abgleich)->whereNotNull('zaehlung')->first();
        abort_if($a === null, 404);

        $zaehlung = $a->zaehlung ?? [];
        $zeilen = [];
        foreach (Kontoabgleiche::STUECKELUNG as $stueck) {
            $anzahl = $zaehlung[$stueck] ?? 0;
            $zeilen[] = ['stueck' => Kontoabgleichliste::stueckLabel($stueck), 'anzahl' => $anzahl, 'summe' => Betrag::euro($stueck * $anzahl)];
        }

        return view('druck.zaehlprotokoll', [
            'verein' => (string) $parameter->wert('verein.name', $a->stichtag),
            'a' => $a,
            'zeilen' => $zeilen,
            'euro' => fn (string $betrag): string => Anzeige::euro($betrag),
        ]);
    }
}

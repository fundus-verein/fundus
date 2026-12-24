<?php

declare(strict_types=1);

namespace App\Filament;

use App\Filament\Seiten\PostUndDokumente\Ausgangliste;
use App\Kommunikation\Ausgang;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Hinweis „✉ 3 im Ausgang“ auf jeder Seite der Verwaltung (5.12.2026). Steht oben in der Seitenleiste unter „Person suchen“ und, in der installierten App,
 * in der Titelleiste; ein Klick öffnet den Ausgang (Fachkonzept 11.3). Nur für Personen, die den Ausgang öffnen dürfen;
 * leer, wenn nichts wartet.
 *
 * Gezählt werden alle wartenden Nachrichten (5.12.2026), der Tooltip nennt die eigenen. Neu gezählt wird
 * bei jedem Seitenwechsel (die Seitenleiste wird neu aufgebaut), auf das Ereignis ausgang-geaendert (Schreib-Dialoge,
 * Ausgang) und sonst alle 30 Sekunden, solange der Browser-Reiter sichtbar ist: So kommen auch Nachrichten aus
 * Automatiken und von anderen Personen an.
 */
final class Ausgangshinweis extends Component
{
    /** „leiste“ (Seitenleiste) oder „titel“ (Titelleiste der App) */
    public string $ort = 'leiste';

    public static function sichtbar(): bool
    {
        return auth()->check() && Ausgangliste::canAccess();
    }

    #[On('ausgang-geaendert')]
    public function neuZaehlen(): void
    {
        // Nur neu zeichnen; render() zählt
    }

    public function render(): View
    {
        $ausgang = app(Ausgang::class);
        $offen = self::sichtbar() ? $ausgang->anzahlOffen() : 0;

        return view('filament.teile.ausgangshinweis', [
            'offen' => $offen,
            'eigene' => $offen > 0 ? $ausgang->anzahlOffen((int) Auth::id()) : 0,
            'url' => Ausgangliste::getUrl(),
            'ort' => $this->ort,
        ]);
    }
}

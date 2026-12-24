<?php

declare(strict_types=1);

namespace App\Filament;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Partner\Schnellsuche as Suche;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Feld „Person suchen“ oben in der Seitenleiste (28.11.2026, Vorschläge A11 und T4, Fachkonzept 19.2).
 *
 * Statt Mitglieder oder Partner zu öffnen, Statusfilter zu lösen und dort zu suchen: Name, Partner- oder
 * Mitgliedsnummer, E-Mail oder IBAN-Ende tippen, ein Treffer öffnet die Partneransicht. Strg+K springt von
 * überall hinein, auch aus einem Eingabefeld (resources/js/tastatur.js); ↑/↓ wählen, Enter öffnet, Esc leert.
 *
 * Nur für Personen mit „Mitglieder sehen“ (wie die Partneransicht); die Suche selbst steht in App\Partner\Schnellsuche.
 * Eingebunden über den Render-Hook SIDEBAR_NAV_START (VerwaltungPanelProvider). Ein zweites Feld steht in der
 * Titelleiste der installierten App (filament.teile.titelleiste, E-54); sichtbar ist immer nur eins, Strg+K springt
 * in das sichtbare. Die beiden unterscheiden sich nur im Präfix ihrer HTML-ids ($ort).
 */
final class Schnellsuche extends Component
{
    public string $suche = '';

    /** „leiste“ (Seitenleiste) oder „titel“ (Titelleiste der App); bestimmt die ids, z. B. fu-schnellsuche-titel */
    public string $ort = 'leiste';

    public static function sichtbar(): bool
    {
        return auth()->check() && PartnerAnsicht::canAccess();
    }

    public function render(): View
    {
        $suchen = self::sichtbar() && Suche::genugText($this->suche);

        return view('filament.teile.schnellsuche', [
            'id' => $this->ort === 'titel' ? 'fu-schnellsuche-titel' : 'fu-schnellsuche',
            'gesucht' => $suchen,
            'treffer' => $suchen ? array_map(fn (array $t): array => $t + ['url' => PartnerAnsicht::getUrl(['partner' => $t['id']])],
                app(Suche::class)->finden($this->suche)) : [],
        ]);
    }
}

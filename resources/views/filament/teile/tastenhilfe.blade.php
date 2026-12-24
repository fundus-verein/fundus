{{--
    Tastenübersicht (Taste „?“ oder Benutzermenü › Tastenkürzel), auf jeder Seite der Verwaltung über den Render-Hook
    BODY_END. Die Tasten selbst stehen in resources/js/tastatur.js, die markierten Knöpfe in App\Filament\Tastatur.
    Der Schalter gilt für diesen Browser (WCAG 2.1.4: Tasten ohne Strg müssen sich abschalten lassen).
--}}
@php
    $tasten = [
        'Überall' => [
            ['?', 'Diese Übersicht'],
            ['Strg + Enter', 'Speichern (im Fenster oder Formular, auch aus einem Textfeld); in Fenstern mit „… und nächste“ diesen Schritt'],
            ['Strg + S', 'Speichern, wie Strg + Enter'],
            ['Strg + K', 'Person suchen (Feld oben in der Seitenleiste)'],
            ['Alt + 1–9', '1. bis 9. Reiter des Bereichs'],
            ['Alt', 'Gedrückt halten: Tasten der Reiter zeigen'],
            ['Esc', 'Fenster schließen'],
            ['Tab', 'Zum nächsten Feld oder Knopf'],
        ],
        'In einer Liste' => [
            ['↓ ↑', 'Zeile markieren'],
            ['Enter', 'Markierte Zeile öffnen (Kontoumsätze: Buchen)'],
            ['/', 'Ins Suchfeld der Liste'],
            ['N', '„… anlegen“ der Liste'],
        ],
        'Im Fenster „Ansehen“ und auf der Partneransicht' => [
            ['← →', 'Voriger / nächster Eintrag der Liste, mit ihren Filtern und ihrer Sortierung'],
        ],
    ];
@endphp
<x-filament::modal id="fundus-tastenhilfe" heading="Tastenkürzel" width="xl" :close-by-clicking-away="true">
    <div class="fu-tastenhilfe">
        @foreach ($tasten as $bereich => $zeilen)
            <h3>{{ $bereich }}</h3>
            <table>
                @foreach ($zeilen as [$taste, $wirkung])
                    <tr>
                        <td>@foreach (explode(' ', $taste) as $teil)@if ($teil === '+') + @else<kbd>{{ $teil }}</kbd> @endif @endforeach</td>
                        <td>{{ $wirkung }}</td>
                    </tr>
                @endforeach
            </table>
        @endforeach
        <p class="fu-tastenhilfe-hinweis">Tasten ohne Strg wirken nicht, solange der Cursor in einem Eingabefeld steht. Auf dem Mac gilt ⌘ statt Strg.</p>
        <label class="fu-tastenhilfe-schalter" x-data="tastenhilfe">
            <input type="checkbox" class="fi-checkbox-input" x-model="an" x-on:change="umschalten()">
            Tasten ohne Strg verwenden (Pfeile, Enter, /, N, ?, Alt + Ziffer). Gilt für diesen Browser.
        </label>
    </div>
</x-filament::modal>
<style>
    .fu-tastenhilfe h3 { font-weight: 600; margin: .75rem 0 .25rem; }
    .fu-tastenhilfe h3:first-child { margin-top: 0; }
    .fu-tastenhilfe table { width: 100%; font-size: .875rem; }
    .fu-tastenhilfe td { padding: .15rem 0; vertical-align: top; }
    .fu-tastenhilfe td:first-child { width: 8.5rem; white-space: nowrap; }
    .fu-tastenhilfe kbd { display: inline-block; min-width: 1.6em; padding: 0 .35em; border: 1px solid var(--gray-300); border-bottom-width: 2px; border-radius: .3rem; background: var(--gray-50); font-family: inherit; font-size: .8rem; text-align: center; }
    .dark .fu-tastenhilfe kbd { border-color: var(--gray-600); background: var(--gray-800); }
    .fu-tastenhilfe-hinweis { margin-top: .75rem; font-size: .8rem; opacity: .75; }
    .fu-tastenhilfe-schalter { display: flex; gap: .5rem; align-items: center; margin-top: .75rem; font-size: .875rem; }
    /* Mit ↑ / ↓ markierte Zeile (tastatur.js): deutlich, auch ohne Farbe erkennbar (WCAG 1.4.1, 2.4.7) */
    tr.fi-ta-row.fu-zeile-markiert { outline: 2px solid var(--primary-600); outline-offset: -2px; background: var(--primary-50); }
    .dark tr.fi-ta-row.fu-zeile-markiert { background: color-mix(in srgb, var(--primary-500) 15%, transparent); }
</style>

{{--
    Tabellen eines Berichts (App\Berichte\Bericht) kompakt auf dem Bildschirm, wie in einer Tabellenkalkulation
    (UI-Leitbild „bessere Excel-Übersicht“). Dieselben Zahlen gehen ins PDF und nach XLSX/ODS.

    @include('filament.seiten.berichte.tabellen', ['bericht' => $bericht])

    Prüfpfad rückwärts (Fachkonzept 10.14, 24.11.2026): Zellen mit einem Verweis (Tabelle::$verweise) sind Links auf die
    Buchungen, Kontoumsätze oder die Buchung dahinter, wenn die Person die Zielseite öffnen darf. Zahlen der Statistik führen
    auf die passende Liste mit gesetzten Filtern (App\Filament\Listenverweis, 6.12.2026).
--}}
@php
    use App\Filament\Querverweise;
@endphp
<style>
    .fundus-bericht a.bericht-verweis { color: inherit; text-decoration: underline dotted rgb(156 163 175); text-underline-offset: 2px; }
    .fundus-bericht a.bericht-verweis:hover { color: rgb(var(--primary-600)); text-decoration-style: solid; }
</style>


<div class="fundus-bericht" style="display: flex; flex-direction: column; gap: 1rem;">
    @if ($bericht->hinweise !== [])
        <div class="rounded-lg" style="border: 1px solid #f59e0b; background: #fffbeb; color: #78350f; padding: .5rem .75rem; font-size: .875rem;">
            <ul style="margin: 0; padding-left: 1.1rem; list-style: disc;">
                @foreach ($bericht->hinweise as $hinweis)
                    <li>{{ $hinweis }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Höchstens zwei Kacheln je Zeile; ab fünf Spalten (Vermögensübersicht, Grenzen) die ganze Zeile (theme.css › fundus-kacheln) --}}
    <div class="fundus-kacheln">
        @foreach ($bericht->tabellen as $t)
            <section @class(['fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10', 'fundus-kachel-breit' => count($t->spalten) >= 5])
                     style="padding: .5rem .75rem;">
                <h3 style="font-weight: 600; font-size: .9rem; margin: 0 0 .35rem;">{{ $t->titel }}</h3>
                <div class="fundus-rollbar">
                <table class="fu-tabelle">
                    <thead>
                        <tr>
                            @foreach ($t->spalten as $i => $spalte)
                                <th style="text-align: {{ $t->rechts($i) ? 'right' : 'left' }}; white-space: nowrap;">{{ $spalte[0] }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($t->zeilen as $z => $zeile)
                            <tr @class(['font-semibold' => in_array($z, $t->summenzeilen, true)])>
                                @foreach ($t->spalten as $s => $spalte)
                                    <td style="text-align: {{ $t->rechts($s) ? 'right' : 'left' }}; {{ $t->rechts($s) ? 'white-space: nowrap; font-variant-numeric: tabular-nums;' : '' }} {{ in_array($z, $t->summenzeilen, true) ? 'font-weight: 600;' : '' }}">@if (isset($t->verweise[$z][$s]) && ($url = Querverweise::ausBericht($t->verweise[$z][$s])))<a href="{{ $url }}" class="bericht-verweis" title="{{ isset($t->verweise[$z][$s]['liste']) ? 'Liste mit diesen Filtern öffnen' : 'Was hinter der Zahl steht: Buchungen bzw. Kontoumsätze' }}">{{ $t->anzeigen($z, $s) }}</a>@else{{ $t->anzeigen($z, $s) }}@endif</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr><td colspan="{{ count($t->spalten) }}" style="color: rgb(107 114 128);">keine Einträge</td></tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
                @if ($t->hinweis)
                    <p style="margin: .3rem 0 0; font-size: .75rem; color: rgb(107 114 128);">{{ $t->hinweis }}</p>
                @endif
            </section>
        @endforeach
    </div>
</div>

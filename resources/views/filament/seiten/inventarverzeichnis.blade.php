{{--
    Inventarverzeichnis zum Stichtag (Fachkonzept 10.15), siehe App\Filament\Seiten\Vereinsleben\Inventarverzeichnisdruck.
    Beim Drucken zeigt das Druck-CSS nur den Bereich .fundus-druck (keine Seitenleiste, kein Kopf).
--}}
@php
    use App\Partner\Darstellung;
    $kopf = 'text-align: left; padding: .3rem .5rem; border-bottom: 1px solid #000; font-weight: 600;';
    $zelle = 'padding: .3rem .5rem; border-bottom: 1px solid #999; vertical-align: top;';
    $euro = \App\Support\Anzeige::euro(...);
@endphp

<x-druckseite :verein="$verein" schrift="10pt">
    <x-slot:titel>Inventarverzeichnis zum {{ Darstellung::datum($standTag) }}</x-slot:titel>
        <p style="margin: .25rem 0 .75rem;">
            Gegenstände im Eigentum des Vereins mit Anschaffungswert (ohne Abschreibungen), Standort und Verbleib am Stichtag.
        </p>

        <h3 style="font-weight: 700; margin: .75rem 0 .25rem;">Bestand</h3>
        <table style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr>
                    <th style="{{ $kopf }} width: 6.5rem;">Nr.</th>
                    <th style="{{ $kopf }}">Gegenstand</th>
                    <th style="{{ $kopf }} width: 6rem;">angeschafft</th>
                    <th style="{{ $kopf }} width: 7rem; text-align: right;">Wert</th>
                    <th style="{{ $kopf }}">Standort</th>
                    <th style="{{ $kopf }}">Verbleib</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($bestand as $g)
                    <tr>
                        <td style="{{ $zelle }}">{{ $g->nummer }}</td>
                        <td style="{{ $zelle }}">{{ $g->bezeichnung }}</td>
                        <td style="{{ $zelle }}">{{ Darstellung::datum($g->anschaffungsdatum) }}</td>
                        <td style="{{ $zelle }} text-align: right;">{{ $euro($g->anschaffungswert) }}</td>
                        <td style="{{ $zelle }}">{{ $g->standort ?? '' }}</td>
                        <td style="{{ $zelle }}">
                            {{ $g->verbleib }}@if ($g->partnername) an {{ $g->partnername }}@endif
                            @if ($g->verbleib !== 'in Nutzung') seit {{ Darstellung::datum($g->seit) }}@endif
                            @if ($g->rueckgabe_bis), Rückgabe bis {{ Darstellung::datum($g->rueckgabe_bis) }}@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="{{ $zelle }}">Am Stichtag steht nichts im Verzeichnis.</td></tr>
                @endforelse
                <tr>
                    <td colspan="3" style="{{ $kopf }} border-bottom: none;">Summe Bestand ({{ count($bestand) }})</td>
                    <td style="{{ $kopf }} border-bottom: none; text-align: right;">{{ $euro($summeBestand) }}</td>
                    <td colspan="2"></td>
                </tr>
            </tbody>
        </table>

        <h3 style="font-weight: 700; margin: 1rem 0 .25rem;">Abgänge {{ substr($standTag, 0, 4) }} bis zum Stichtag</h3>
        <table style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr>
                    <th style="{{ $kopf }} width: 6.5rem;">Nr.</th>
                    <th style="{{ $kopf }}">Gegenstand</th>
                    <th style="{{ $kopf }} width: 6rem;">am</th>
                    <th style="{{ $kopf }} width: 7rem; text-align: right;">Wert</th>
                    <th style="{{ $kopf }}">Art</th>
                    <th style="{{ $kopf }}">Begründung, Beschluss</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($abgaenge as $g)
                    <tr>
                        <td style="{{ $zelle }}">{{ $g->nummer }}</td>
                        <td style="{{ $zelle }}">{{ $g->bezeichnung }}</td>
                        <td style="{{ $zelle }}">{{ Darstellung::datum($g->seit) }}</td>
                        <td style="{{ $zelle }} text-align: right;">{{ $euro($g->anschaffungswert) }}</td>
                        <td style="{{ $zelle }}">{{ $g->verbleib }}@if ($g->partnername) an {{ $g->partnername }}@endif</td>
                        <td style="{{ $zelle }}">{{ $g->begruendung }}@if ($g->beschluss) ({{ $g->beschluss }})@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="{{ $zelle }}">Keine Abgänge.</td></tr>
                @endforelse
                @if ($abgaenge !== [])
                    <tr>
                        <td colspan="3" style="{{ $kopf }} border-bottom: none;">Summe Abgänge ({{ count($abgaenge) }})</td>
                        <td style="{{ $kopf }} border-bottom: none; text-align: right;">{{ $euro($summeAbgaenge) }}</td>
                        <td colspan="2"></td>
                    </tr>
                @endif
            </tbody>
        </table>

        <p style="margin-top: 1rem; font-size: .85em;">Erstellt mit Fundus am {{ Darstellung::datum(now()->toDateString()) }}.</p>
</x-druckseite>

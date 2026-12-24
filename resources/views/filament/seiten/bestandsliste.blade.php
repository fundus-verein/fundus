{{--
    Druckliste zur jährlichen Bestandsbestätigung (Fachkonzept 10.15), siehe App\Filament\Seiten\Vereinsleben\Bestandsliste.
    Beim Drucken zeigt das Druck-CSS nur den Bereich .fundus-druck (keine Seitenleiste, kein Kopf).
--}}
@php
    use App\Partner\Darstellung;
    $kopf = 'text-align: left; padding: .3rem .5rem; border-bottom: 1px solid #000; font-weight: 600;';
    $zelle = 'padding: .35rem .5rem; border-bottom: 1px solid #999; vertical-align: top;';
@endphp

<x-druckseite :verein="$verein" schrift="11pt">
    <x-slot:titel>Bestandsbestätigung {{ $jahrWert }}</x-slot:titel>
        <p style="margin: .25rem 0;">
            Leihnehmer: <strong>{{ $leihnehmer }}</strong>@if ($ort), {{ $ort }}@endif
        </p>
        <p style="margin: .25rem 0 .75rem;">
            Folgende Gegenstände im Eigentum des Vereins sind Ihnen überlassen (Stand {{ Darstellung::datum($stand) }}).
            Bitte prüfen Sie, ob sie vorhanden sind, kreuzen Sie an und senden Sie die unterschriebene Liste zurück.
        </p>

        <table style="width: 100%; border-collapse: collapse;">
            <thead>
                <tr>
                    <th style="{{ $kopf }} width: 7rem;">Nr.</th>
                    <th style="{{ $kopf }}">Gegenstand</th>
                    <th style="{{ $kopf }}">Standort</th>
                    <th style="{{ $kopf }} width: 7rem;">überlassen seit</th>
                    <th style="{{ $kopf }} width: 6rem; text-align: center;">vorhanden</th>
                    <th style="{{ $kopf }} width: 6rem; text-align: center;">fehlt</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($gegenstaende as $g)
                    <tr>
                        <td style="{{ $zelle }}">{{ $g->nummer }}</td>
                        <td style="{{ $zelle }}">{{ $g->bezeichnung }}</td>
                        <td style="{{ $zelle }}">{{ $g->standort ?? '' }}</td>
                        <td style="{{ $zelle }}">{{ Darstellung::datum($g->ab) }}</td>
                        <td style="{{ $zelle }} text-align: center;">☐</td>
                        <td style="{{ $zelle }} text-align: center;">☐</td>
                    </tr>
                @empty
                    <tr><td colspan="6" style="{{ $zelle }}">Zurzeit ist nichts überlassen.</td></tr>
                @endforelse
            </tbody>
        </table>

        <p style="margin: 1rem 0 .25rem;">Bemerkungen:</p>
        <div style="border-bottom: 1px solid #999; height: 1.6rem;"></div>
        <div style="border-bottom: 1px solid #999; height: 1.6rem;"></div>

        <div style="display: flex; gap: 2rem; margin-top: 2.5rem;">
            <div style="flex: 1; border-top: 1px solid #000; padding-top: .25rem;">Ort, Datum</div>
            <div style="flex: 2; border-top: 1px solid #000; padding-top: .25rem;">Unterschrift und Name in Druckbuchstaben (für den Leihnehmer)</div>
        </div>
</x-druckseite>

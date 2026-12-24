{{--
    Kopf einer Mail (Von, An, Kopie, Datum) und ihre Anhänge, jeder einzeln herunterzuladen (eingangsmail-ansicht).
    Optional $abgelegt (Dateiname => Dokument): Anlagen, die als eigenes Dokument im DMS liegen, bekommen dahinter
    einen Link auf ihr Dokument (24.11.2026, EML-Viewer), etwa um eine Rechnung gleich als Beleg einzuordnen.
--}}
@php $feld = 'opacity: .7; padding-right: .75rem; white-space: nowrap; vertical-align: top;'; @endphp
<table style="border-collapse: collapse;">
    @foreach ($inhalt->kopf as $name => $wert)
        <tr><td style="{{ $feld }}">{{ $name }}</td><td style="overflow-wrap: anywhere;">{{ $wert }}</td></tr>
    @endforeach
    @if ($inhalt->anhaenge !== [])
        <tr><td style="{{ $feld }}">Anhänge</td><td>
            @foreach ($inhalt->anhaenge as $a)
                <a href="{{ route('filament.verwaltung.eingangsmail.anhang', ['mail' => $id, 'pfad' => $a['pfad']]) }}" style="text-decoration: underline;"
                   title="{{ $a['mime'] }}, {{ \Illuminate\Support\Number::fileSize($a['groesse'], 1) }}">{{ $a['dateiname'] }}</a>@if ($a['eingebettet']) <span style="opacity: .6;">(im Text)</span>@endif
                @if (($ziel = isset($abgelegt[$a['dateiname']]) ? \App\Filament\Querverweise::dokument($abgelegt[$a['dateiname']]) : null) !== null)
                    <a href="{{ $ziel }}" style="opacity: .8; text-decoration: underline;" title="Als eigenes Dokument abgelegt: dort ansehen und einordnen">(Dokument {{ $abgelegt[$a['dateiname']] }})</a>
                @endif
                @if (! $loop->last) · @endif
            @endforeach
        </td></tr>
    @endif
</table>

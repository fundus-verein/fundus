{{--
    Verlauf eines Vereinsparameters (Reiter Einrichtung, Aktion „Verlauf“).
    Erwartet: $verlauf = ['werte' => [...], 'antraege' => [...]], $heute (JJJJ-MM-TT)
    Oben die Stände mit Gültigkeit, darunter die Anträge (Vier-Augen-Freigabe, Fachkonzept 5.12 Regel 8).
--}}
@php
    $datum = fn (?string $d): string => $d === null ? '' : date('d.m.Y', strtotime($d));
    $status = [
        'beantragt' => ['wartet auf zweite Person', 'warning'],
        'umgesetzt' => ['umgesetzt', 'success'],
        'abgelehnt' => ['abgelehnt', 'danger'],
        'zurueckgezogen' => ['zurückgezogen', 'gray'],
    ];
@endphp

@if ($verlauf['werte'] === [])
    <p style="opacity: .7;">Noch kein eigener Wert. Es gilt die Plattform-Vorgabe.</p>
@else
    <table class="fu-tabelle">
        <thead>
            <tr>
                <th style="width: 13rem;">Zeitraum</th>
                <th>Wert</th>
                <th>Grundlage, Kommentar</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($verlauf['werte'] as $z)
                @php
                    $gilt = $z->ab <= $heute && ($z->bis === null || $heute < $z->bis);
                @endphp
                <tr style="{{ $gilt ? 'font-weight: 600;' : 'opacity: .7;' }}">
                    <td>
                        ab {{ $datum($z->ab) }}@if ($z->bis !== null) bis {{ $datum(date('Y-m-d', strtotime($z->bis.' -1 day'))) }}@endif
                        @if ($gilt)
                            <x-filament::badge color="success" size="sm" style="display: inline-flex;">gilt</x-filament::badge>
                        @elseif ($z->ab > $heute)
                            <x-filament::badge color="info" size="sm" style="display: inline-flex;">geplant</x-filament::badge>
                        @endif
                    </td>
                    <td>{{ $z->anzeige }}<br><span style="opacity: .7; font-weight: 400;">{{ $z->herkunft }}</span></td>
                    <td style="font-weight: 400;">{{ $z->grundlage ?? '–' }}@if ($z->kommentar)<br><span style="opacity: .7;">{{ $z->kommentar }}</span>@endif</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if ($verlauf['antraege'] !== [])
    <h3 style="margin-top: 1.25rem; font-weight: 600;">Anträge</h3>
    <table class="fu-tabelle">
        <thead>
            <tr>
                <th>Wert ab</th>
                <th>Beantragt</th>
                <th>Stand</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($verlauf['antraege'] as $a)
                <tr>
                    <td>{{ $a->anzeige }} ab {{ $datum($a->ab) }}</td>
                    <td>{{ $a->von }}, {{ $datum(substr((string) $a->beantragt_am, 0, 10)) }}</td>
                    <td>
                        @if ($a->ohne_zweitfreigabe)
                            <x-filament::badge color="warning" size="sm" style="display: inline-flex;">ohne Zweitfreigabe</x-filament::badge>
                        @else
                            <x-filament::badge :color="$status[$a->status][1]" size="sm" style="display: inline-flex;">{{ $status[$a->status][0] }}</x-filament::badge>
                            @if ($a->entschieden) von {{ $a->entschieden }}@endif
                            @if ($a->ablehnungsgrund)<br><span style="opacity: .7;">{{ $a->ablehnungsgrund }}</span>@endif
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

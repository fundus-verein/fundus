{{--
    Einrichtungsassistent (Fachkonzept 5.12, 21.2), siehe App\Filament\Seiten\Verwaltung\Einrichtungsassistent.
    Kompakt wie eine Excel-Übersicht: eine Zeile je Schritt, nichts von fremden Servern.
--}}
@php
    $symbol = ['erledigt' => '✔ erledigt', 'offen' => '✖ offen', 'optional' => '○ optional'];
    $farbe = ['erledigt' => '#15803d', 'offen' => '#b91c1c', 'optional' => '#6b7280'];
@endphp

<x-filament-panels::page>
    {{-- Schrittleiste und „Nächster Schritt“ (Baukasten „Ablauf“); die Zahl der erledigten Pflichtschritte steht als Zusatz darunter --}}
    {{ $ablauf->ansicht() }}
    @if ($inEinrichtung)
        <div style="font-size: .85rem;"><strong>{{ $erledigt }} von {{ $gesamt }} Pflichtschritten erledigt.</strong> Zum Schluss legst du auf der Seite „Abnahme“ den Stand vor.</div>
    @endif

    <table class="fu-tabelle" style="margin-top: .75rem;">
        <thead><tr>
            <th>Status</th><th>Schritt</th><th>Stand</th>
            <th>Maske</th><th></th>
        </tr></thead>
        <tbody>
            @foreach ($schritte as $s)
                <tr>
                    <td style="white-space: nowrap; color: {{ $farbe[$s['status']] }}; font-weight: 600;">{{ $symbol[$s['status']] }}</td>
                    <td><strong>{{ $loop->iteration }}. {{ $s['titel'] }}</strong><br><span style="opacity: .75;">{{ $s['hinweis'] }}</span></td>
                    <td style="opacity: .85;">{{ $s['detail'] !== '' ? $s['detail'] : ($s['parameter']['gesamt'] > 0 ? $s['parameter']['gesamt'].' Pflichtparameter bestätigt' : '–') }}</td>
                    <td>
                        @foreach ($links[$s['schluessel']] as $l)
                            <a href="{{ $l['url'] }}" style="text-decoration: underline;">{{ $l['label'] }}</a>@if (! $loop->last) · @endif
                        @endforeach
                    </td>
                    <td style="text-align: right; white-space: nowrap;">
                        @if ($s['schluessel'] === 'postfach')
                            <x-filament::button size="xs" color="gray" icon="heroicon-o-signal" wire:click="mountAction('mailTesten')">
                                Verbindung testen …
                            </x-filament::button>
                        @endif
                        @if ($inEinrichtung && $s['bestaetigbar'] !== [])
                            <x-filament::button size="xs" color="gray" wire:click="mountAction('bestaetigen', { schritt: '{{ $s['schluessel'] }}' })">
                                Bestätigen ({{ count($s['bestaetigbar']) }})
                            </x-filament::button>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-filament-panels::page>

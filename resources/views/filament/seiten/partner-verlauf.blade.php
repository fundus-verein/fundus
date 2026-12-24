{{--
    Verlauf einer Merkmalsgruppe als Tabelle (Teil von partner-ansicht).
    Sichtbar ist nur, was am Stichtag gilt oder geplant ist; frühere Zeilen per „Verlauf zeigen“.
    Erwartet: $gruppe, $verlauf, $tag (Stichtag; nicht $stichtag, das ist die Livewire-Eigenschaft und oft leer)
--}}
@php
    use App\Partner\Darstellung;
@endphp

@if ($verlauf === [])
    <p style="opacity: .7;">Nicht erfasst.</p>
@else
    @php $zeigen = Darstellung::sichtbarImVerlauf($verlauf, $tag); @endphp
    <table class="fu-tabelle" x-data="{ alle: false }">
        <thead>
            <tr>
                <th style="width: 10rem;">Zeitraum</th>
                <th>Wert</th>
                    <th style="width: 8rem;"></th>
            </tr>
        </thead>
        <tbody>
            @foreach ($verlauf as $i => $z)
                @php
                    $gilt = $z->ab <= $tag && ($z->bis === null || $tag < $z->bis);
                    $kuenftig = $z->ab > $tag;
                @endphp
                <tr style="{{ $gilt ? 'font-weight: 600;' : 'opacity: .65;' }}{{ $zeigen[$i] ? '' : ' display: none;' }}" {!! $zeigen[$i] ? '' : 'x-show="alle"' !!}>
                    <td style="white-space: nowrap;">
                        {{ Darstellung::zeitraum($z->ab, $z->bis) }}
                        @if ($gilt)
                            <x-filament::badge color="success" size="sm" style="display: inline-flex;">gilt</x-filament::badge>
                        @elseif ($kuenftig)
                            <x-filament::badge color="info" size="sm" style="display: inline-flex;">geplant</x-filament::badge>
                        @endif
                    </td>
                    <td>{{ Darstellung::text($gruppe, $z) }}</td>
                        <td>
                            {{ ($this->korrigierenAction)(['gruppe' => $gruppe->value, 'zustand' => $z->id]) }}
                        </td>
                </tr>
            @endforeach
        </tbody>
        @include('filament.seiten.partner-verlauf-umschalter', ['anzahl' => count($verlauf) - count(array_filter($zeigen)), 'spalten' => 3])
    </table>
@endif

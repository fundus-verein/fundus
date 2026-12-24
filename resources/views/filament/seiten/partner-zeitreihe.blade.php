{{--
    Zeilen einer Zeitreihe in der Übersichts-Tabelle der Partneransicht (Teil von partner-uebersicht), für alles außer
    den Stammdaten (die haben partner-stammzeilen mit Korrigieren je Zeile). Neueste Zeile oben, nur gültiger und
    geplanter Stand sichtbar, frühere per „Verlauf (n)“ (Darstellung::sichtbarImVerlauf, 18.11.2026).
    Erwartet: $titel, $verlauf (Zustände mit ab, bis), $text (Closure: Zustand → string), $tag;
    optional $abzeichen (Closure: Zustand → [Text, Farbe] oder null), $aktionen (Liste von Aktionen für die oberste
    Zeile), $verweis (Link in eine andere Liste: href, tooltip, icon, text; ohne href ausgegraut), $leer (Text, wenn es
    keinen Zustand gibt), $unter (Kleingedrucktes unter dem Wert der obersten Zeile: Text oder Liste von Absätzen
    ['text' => …, 'aktionen' => [kleine Links dahinter]], z. B. „korrigieren“ an der Mandatserteilung, 2.12.2026).
--}}
@php
    use App\Partner\Darstellung;

    $verlauf = array_reverse($verlauf, true);
    $zeigen = Darstellung::sichtbarImVerlauf($verlauf, $tag);
    $versteckt = count($verlauf) - count(array_filter($zeigen));
    $abzeichen ??= null;
    $aktionen ??= [];
    $unter ??= null;
    $verweis ??= null;
    // Viele Aktionen (SEPA-Mandat, 2.12.2026) dürfen umbrechen, damit die Spalte „Wert“ bei 1280 px breit bleibt
    $umbrechen = count($aktionen) > 2;
    $erste = true;
@endphp
<tbody x-data="{ alle: false }">
    @if ($verlauf === [])
        <tr>
            <td style="font-weight: 600; white-space: nowrap;">{{ $titel }}</td>
            <td colspan="2" style="opacity: .7;">{{ $leer ?? 'Nicht erfasst.' }}</td>
            <td style="white-space: nowrap; text-align: right;">
                <span style="display: inline-flex; gap: .75rem; align-items: center;">@foreach ($aktionen as $aktion){{ $aktion }}@endforeach@if ($verweis !== null)<x-filament::link :href="$verweis['href']" size="sm" :disabled="$verweis['href'] === null" :tooltip="$verweis['tooltip']" :icon="$verweis['icon']">{{ $verweis['text'] }}</x-filament::link>@endif</span>
            </td>
        </tr>
    @endif
    @foreach ($verlauf as $i => $z)
        @php
            $gilt = $z->ab <= $tag && ($z->bis === null || $tag < $z->bis);
            $diese = $zeigen[$i] && $erste;
            $erste = $erste && ! $zeigen[$i];
            $ab = $abzeichen === null ? null : $abzeichen($z);
        @endphp
        <tr @if (! $zeigen[$i]) x-show="alle" style="display: none;" @endif>
            <td style="font-weight: 600; white-space: nowrap;">
                @if ($diese)
                    {{ $titel }}
                    @if ($versteckt > 0)
                        <button type="button" x-on:click="alle = ! alle" style="font-weight: 400; font-size: .75rem; opacity: .7; text-decoration: underline; margin-left: .25rem;">
                            <span x-show="! alle">Verlauf ({{ $versteckt }})</span>
                            <span x-show="alle" style="display: none;">ausblenden</span>
                        </button>
                    @endif
                @endif
            </td>
            <td style="{{ $gilt ? ' font-weight: 600;' : ' opacity: .65;' }}">
                {{ $text($z) }}
                @if ($ab !== null)
                    <x-filament::badge :color="$ab[1]" size="sm" style="display: inline-flex;">{{ $ab[0] }}</x-filament::badge>
                @endif
                @if ($diese && $unter !== null)
                    @foreach (is_array($unter) ? $unter : [['text' => $unter, 'aktionen' => []]] as $absatz)
                        <div style="font-weight: 400; font-size: .75rem;"><span style="opacity: .75;">{{ $absatz['text'] }}</span>@foreach ($absatz['aktionen'] as $aktion) <span style="display: inline-flex; margin-left: .35rem;">{{ $aktion }}</span>@endforeach</div>
                    @endforeach
                @endif
            </td>
            <td style="white-space: nowrap;{{ $gilt ? '' : ' opacity: .65;' }}">
                {{ Darstellung::zeitraum($z->ab, $z->bis) }}
                @if ($gilt)
                    <x-filament::badge color="success" size="sm" style="display: inline-flex;">gilt</x-filament::badge>
                @elseif ($z->ab > $tag)
                    <x-filament::badge color="info" size="sm" style="display: inline-flex;">geplant</x-filament::badge>
                @endif
            </td>
            <td style="white-space: nowrap; text-align: right;{{ $umbrechen ? ' white-space: normal;' : '' }}">
                @if ($diese)
                    <span style="display: inline-flex; gap: .15rem .75rem; align-items: center; justify-content: flex-end;{{ $umbrechen ? ' flex-wrap: wrap; max-width: 17rem;' : '' }}">@foreach ($aktionen as $aktion){{ $aktion }}@endforeach@if ($verweis !== null)<x-filament::link :href="$verweis['href']" size="sm" :disabled="$verweis['href'] === null" :tooltip="$verweis['tooltip']" :icon="$verweis['icon']">{{ $verweis['text'] }}</x-filament::link>@endif</span>
                @endif
            </td>
        </tr>
    @endforeach
</tbody>

{{--
    Zeilen einer Merkmalsgruppe in der Stammdaten-Tabelle der Partneransicht (Teil von partner-ansicht).
    Neueste Zeile oben: gültiger oder geplanter Wert mit „Ändern ab …“ und „Beenden …“, frühere Zeilen
    per „Verlauf“ aufklappbar (jede mit „Korrigieren“). Eine Tabelle für alle Gruppen statt einer Karte je Gruppe
    (22.11.2026).
    Erwartet: $titel, $gruppe, $verlauf, $schluessel, $beenden (bool), $tag, $zuletzt (Protokolleintrag je Zeile, leer ohne Recht)
--}}
@php
    use App\Partner\Darstellung;

    $verlauf = array_reverse($verlauf, true);
    $zeigen = Darstellung::sichtbarImVerlauf($verlauf, $tag);
    $versteckt = count($verlauf) - count(array_filter($zeigen));
    $erste = true;
@endphp
<tbody x-data="{ alle: false }">
    @if ($verlauf === [])
        <tr>
            <td style="font-weight: 600;">{{ $titel }}</td>
            <td colspan="3" style="opacity: .7;">Nicht erfasst.</td>
        </tr>
    @endif
    @foreach ($verlauf as $i => $z)
        @php
            $gilt = $z->ab <= $tag && ($z->bis === null || $tag < $z->bis);
            $kuenftig = $z->ab > $tag;
            $diese = $zeigen[$i] && $erste;
            $erste = $erste && ! $zeigen[$i];
        @endphp
        <tr @if (! $zeigen[$i]) x-show="alle" style="display: none;" @endif>
            <td style="font-weight: 600; white-space: nowrap;">
                @if ($diese)
                    {{ $titel }}
                    @if ($versteckt > 0)
                        <button type="button" x-on:click="alle = ! alle" style="display: block; font-weight: 400; font-size: .75rem; opacity: .7; text-decoration: underline;">
                            <span x-show="! alle">Verlauf ({{ $versteckt }})</span>
                            <span x-show="alle" style="display: none;">Verlauf ausblenden</span>
                        </button>
                    @endif
                @endif
            </td>
            <td style="{{ $gilt ? ' font-weight: 600;' : ' opacity: .65;' }}">{{ Darstellung::text($gruppe, $z) }}</td>
            <td style="white-space: nowrap;{{ $gilt ? '' : ' opacity: .65;' }}">
                {{ Darstellung::zeitraum($z->ab, $z->bis) }}
                {{-- „zuletzt geändert von … am …“ aus dem Änderungsprotokoll (Backlog 3, Teil D) --}}
                @include('filament.seiten.partner-zuletzt', ['eintrag' => $zuletzt[$z->id] ?? null])
                @if ($gilt)
                    <x-filament::badge color="success" size="sm" style="display: inline-flex;">gilt</x-filament::badge>
                @elseif ($kuenftig)
                    <x-filament::badge color="info" size="sm" style="display: inline-flex;">geplant</x-filament::badge>
                @endif
            </td>
            <td style="white-space: nowrap; text-align: right;">
                <span style="display: inline-flex; gap: .75rem; align-items: center; justify-content: flex-end;">
                    @if ($diese)
                        {{ ($this->aendernAction)(['gruppe' => $gruppe->value, 'schluessel' => $schluessel]) }}
                        @if ($beenden)
                            {{ ($this->beendenAction)(['gruppe' => $gruppe->value, 'schluessel' => $schluessel]) }}
                        @endif
                    @endif
                    {{ ($this->korrigierenAction)(['gruppe' => $gruppe->value, 'zustand' => $z->id]) }}
                </span>
            </td>
        </tr>
    @endforeach
</tbody>

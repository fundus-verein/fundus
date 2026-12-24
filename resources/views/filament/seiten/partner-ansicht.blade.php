{{--
    Ansicht eines Partners (App\Filament\Seiten\Mitglieder\PartnerAnsicht).
    Reiter (18.11.2026); Stammdaten, Mitgliedschaft und Beiträge & Bank stehen seit 26.11.2026 zusammen im Reiter
    „Übersicht“ (partner-uebersicht), der Kurzüberblick darüber ist entfallen.
    Alle Reiter werden gerendert und nur per Alpine ein- und ausgeblendet: Wechseln ohne Serveranfrage,
    und der Reiter bleibt nach einer Aktion offen. $reiter steht in der Adresse (#[Url]).
    Je Merkmalsgruppe: der gültige Wert, der übrige Verlauf aufklappbar.
    Eigene CSS-Klassen gibt es nicht (Filament bringt sein CSS fertig mit), daher kleine Inline-Stile.
--}}
@php

    // Dicht wie eine Tabellenkalkulation: kleine Schrift, wenig Innenabstand
    // Abschnitte nebeneinander, höchstens zwei (theme.css › fundus-kacheln)
    $raster = '--kachel-min: 30rem; --kachel-abstand: .75rem;';
@endphp

<x-filament-panels::page>
    @if ($this->eingebettet)
        {{-- Im Seitenpanel einer Liste (Partnerpanel): nur der Partner, ohne Rahmen der Verwaltung --}}
        <style>
            .fi-sidebar, .fi-sidebar-close-overlay, .fi-topbar, .fi-topbar-ctn, .fi-page-sub-navigation-tabs, .fi-page-sub-navigation-dropdown, .fu-titelleiste-leiste { display: none !important; }
            .fi-main-ctn, .fi-main { margin-inline-start: 0 !important; padding-top: 0 !important; }
        </style>
        @if (request()->boolean('ablauf'))
            {{-- Ablauf aus einer anderen Seite (z. B. Kündigung aus dem Eingang): Ist kein Dialog mehr offen, ist er zu Ende, und
                 das Panel darüber schließt sich (partnerpanel). Kurz warten, weil ein Schritt den nächsten Dialog erst öffnet. --}}
            <div x-data="{ offenGewesen: false, ruhig: 0 }" x-init="setInterval(() => {
                    const offen = document.querySelector('.fi-modal.fi-modal-open') !== null;
                    if (offen) { offenGewesen = true; ruhig = 0; return; }
                    if (offenGewesen && ++ruhig >= 3) { offenGewesen = false; window.parent.postMessage({ fundus: 'ablauf-fertig' }, window.location.origin); }
                }, 300)" style="display: none;"></div>
        @endif
    @endif
    <div x-data="{ reiter: $wire.entangle('reiter') }" style="display: flex; flex-direction: column; gap: .75rem;">
    @foreach ($zusammengehoerige as $z)
        <div role="status" style="padding: .35rem .75rem; border: 1px solid {{ $z['aufgehoben'] ? 'rgba(127,127,127,.35)' : '#b45309' }}; border-radius: .5rem; font-size: .8125rem;{{ $z['aufgehoben'] ? ' opacity: .7;' : '' }}">{{ $z['text'] }}: <a href="{{ $z['url'] }}" style="text-decoration: underline;">{{ $z['name'] }}</a> @include('filament.teile.vermerk', ['text' => $z['vermerk']])</div>
    @endforeach
    {{-- Reiter linksbündig oben (UI-Leitbild) --}}
    <x-filament::tabs style="justify-content: flex-start; margin-inline: 0;">
        @foreach ($reiterliste as $schluessel => $r)
            <x-filament::tabs.item :active="$reiter === $schluessel" :alpine-active="'reiter === \''.$schluessel.'\''" x-on:click="reiter = '{{ $schluessel }}'" :badge="$r['zusatz']">
                {{ $r['titel'] }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    @if (array_key_exists('uebersicht', $reiterliste))
    <div x-show="reiter === 'uebersicht'" @if ($reiter !== 'uebersicht') style="display: none;" @endif>
        <div style="display: flex; flex-direction: column; gap: .75rem;">
            @include('filament.seiten.partner-uebersicht')
        </div>
    </div>
    @endif

    @if (array_key_exists('kommunikation', $reiterliste))
    {{-- Außen nur Ein-/Ausblenden: x-show entfernt beim Zeigen die display-Angabe, darum das Raster innen --}}
    <div x-show="reiter === 'kommunikation'" @if ($reiter !== 'kommunikation') style="display: none;" @endif>
    <div class="fundus-kacheln" style="{{ $raster }}">
    {{-- Kommunikation (11.2, 11.4): Kanal je Zweck mit Begründung, Vorgaben, Einwilligungen --}}
    <x-filament::section heading="Kommunikation" style="grid-column: 1 / -1;">
        <x-slot name="afterHeader">{{ $this->vorgabeSetzenAction }}</x-slot>
        <div class="fundus-kacheln">
            {{-- Oben der Grundweg mit den Abweichungen (V13); die volle Tabelle je Zweck zum Nachprüfen aufklappbar --}}
            <div>
                <div style="padding: .25rem .5rem;">@include('filament.teile.versandwege', ['versand' => $kommunikation['versand']])</div>
                <details style="margin-top: .5rem;">
                    <summary style="cursor: pointer; font-size: .8125rem; padding: 0 .5rem;">Alle {{ count($kommunikation['kanaele']) }} Zwecke zeigen</summary>
                <div style="overflow-x: auto;"><table class="fu-tabelle">
                    <thead><tr><th>Zweck</th><th>Kanal am {{ date('d.m.Y', strtotime($tag)) }}</th></tr></thead>
                    <tbody>
                        @foreach ($kommunikation['kanaele'] as ['zweck' => $kzweck, 'weg' => $weg])
                            <tr>
                                <td>{{ $kzweck }}</td>
                                <td title="{{ implode(' · ', $weg->begruendung) }}">
                                    @if ($weg->kanal === null)
                                        <span style="opacity: .6;">kein Versand ({{ $weg->ausgeschlossen }})</span>
                                    @else
                                        <span style="font-weight: 600;">{{ \App\Kommunikation\Kommunikationsvorgaben::KANAELE[$weg->kanal] }}</span>
                                        <span style="opacity: .7;">{{ $weg->email ?? $weg->anschrift }}</span>
                                    @endif
                                    @if ($weg->klaerung)
                                        <span style="color: rgb(217,119,6);">· zu klären</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table></div>
                </details>
            </div>
            <div>
                <div style="overflow-x: auto;"><table class="fu-tabelle">
                    <thead><tr><th colspan="3">Vorgaben</th></tr></thead>
                    <tbody>
                        @forelse ($kommunikation['vorgaben'] as $v)
                            <tr>
                                <td>{{ $v->kommunikationszweck === 'alle' ? 'allgemein' : $v->zweck }}</td>
                                <td>
                                    <span style="font-weight: 600;">{{ \App\Kommunikation\Kommunikationsvorgaben::KANAELE[$v->kanal] }}</span>
                                    @if ($v->ziel)<span style="opacity: .7;">an {{ $v->ziel }}</span>@endif
                                    <span style="opacity: .6;">{{ \App\Partner\Darstellung::zeitraum($v->ab, $v->bis) }}</span>
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    @if ($v->ab <= $tag)
                                        {{ ($this->vorgabeAufhebenAction)(['zweck' => $v->kommunikationszweck]) }}
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td style="opacity: .7;" colspan="3">Keine; es gilt der Standardkanal je Zweck.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
                <div style="overflow-x: auto;"><table class="fu-tabelle" style="margin-top: .75rem;">
                    <thead><tr><th colspan="3">Einwilligungen</th></tr></thead>
                    <tbody>
                        @php($nieErteilt = array_values(array_filter($kommunikation['einwilligungen'], fn ($e) => $e->erteilt === null)))
                        @foreach (array_filter($kommunikation['einwilligungen'], fn ($e) => $e->erteilt !== null) as $e)
                            <tr>
                                <td>{{ $e->bezeichnung }}</td>
                                <td title="{{ $e->wortlaut }}">
                                    @if ($e->erteilt === null)
                                        <span style="opacity: .6;">nicht erteilt</span>
                                    @elseif ($e->erteilt === false)
                                        <span style="opacity: .6;">widerrufen seit {{ date('d.m.Y', strtotime($e->ab)) }}</span>
                                    @elseif ($e->wirksam)
                                        <span style="font-weight: 600;">erteilt</span>
                                        <span style="opacity: .6;">seit {{ date('d.m.Y', strtotime($e->ab)) }}, {{ \App\Kommunikation\Einwilligungen::WEGE[$e->weg] ?? $e->weg }}{{ $e->bestaetigt_am ? ', bestätigt '.date('d.m.Y', strtotime($e->bestaetigt_am)) : '' }}</span>
                                    @else
                                        <span style="color: rgb(217,119,6);">wartet auf Bestätigung</span>
                                        <span style="opacity: .6;">erteilt {{ date('d.m.Y', strtotime($e->ab)) }}</span>
                                    @endif
                                </td>
                                <td style="text-align: right; white-space: nowrap;">
                                    @if ($e->erteilt === true)
                                        @if (! $e->wirksam && $e->bestaetigt_am === null)
                                            {{ ($this->einwilligungBestaetigenAction)(['zweck' => $e->schluessel]) }}
                                        @endif
                                        {{ ($this->einwilligungWiderrufenAction)(['zweck' => $e->schluessel]) }}
                                    @else
                                        {{ ($this->einwilligungErteilenAction)(['zweck' => $e->schluessel]) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        {{-- Nie erteilte in einer Zeile statt je einer leeren Zeile (V13) --}}
                        @if ($nieErteilt !== [])
                            <tr>
                                <td style="opacity: .7;">nicht erteilt</td>
                                <td colspan="2">
                                    @foreach ($nieErteilt as $e)
                                        <span style="display: inline-flex; gap: .25rem; align-items: center; margin-right: .75rem;" title="{{ $e->wortlaut }}">{{ $e->bezeichnung }} {{ ($this->einwilligungErteilenAction)(['zweck' => $e->schluessel]) }}</span>
                                    @endforeach
                                </td>
                            </tr>
                        @endif
                    </tbody>
                </table></div>
                <div style="overflow-x: auto;"><table class="fu-tabelle" style="margin-top: .75rem;">
                    <thead><tr><th colspan="5">Korrespondenz <span style="font-weight: 400;">· gesendet ↗ und eingegangen ↙</span></th></tr></thead>
                    <tbody>
                        @forelse ($kommunikation['verlauf'] as $n)
                            <tr>
                                <td style="width: 1.25rem; opacity: .7;" title="{{ $n->richtung === 'ein' ? 'eingegangen' : 'gesendet' }}">{{ $n->richtung === 'ein' ? '↙' : '↗' }}</td>
                                <td style="white-space: nowrap; opacity: .7;">{{ date('d.m.Y', strtotime($n->zeit)) }}</td>
                                <td>{{ $n->betreff }} <span style="opacity: .6;">{{ $n->zusatz }}</span></td>
                                <td style="white-space: nowrap;">{{ $n->kanal }}@if ($n->stand) <span style="{{ $n->gefahr ? 'color: rgb(220 38 38);' : 'opacity: .7;' }}">· {{ $n->stand }}</span>@endif</td>
                                <td style="width: 1.5rem; text-align: right;">
                                    {{ match ($n->richtung) { 'aus' => ($this->nachrichtAnsehenAction)(['id' => $n->id]), 'system' => ($this->systemmailAnsehenAction)(['id' => $n->id]), default => ($this->eingangsmailAnsehenAction)(['id' => $n->id]) } }}
                                </td>
                            </tr>
                        @empty
                            <tr><td style="opacity: .7;" colspan="5">Noch keine Nachrichten.</td></tr>
                        @endforelse
                    </tbody>
                </table></div>
            </div>
        </div>
    </x-filament::section>

    </div>
    </div>
    @endif

    @if (array_key_exists('dokumente', $reiterliste))
    {{-- Außen nur Ein-/Ausblenden: x-show entfernt beim Zeigen die display-Angabe, darum das Raster innen --}}
    <div x-show="reiter === 'dokumente'" @if ($reiter !== 'dokumente') style="display: none;" @endif>
    <div class="fundus-kacheln" style="{{ $raster }}">
    {{-- Dokumente zum Partner (11.7 „am Objekt sichtbar“); nur die, deren Art die Person sehen darf --}}
    @if ($dokumente !== null)
        <x-filament::section heading="Dokumente">
            @forelse ($dokumente as $d)
                <div style="display: flex; gap: .75rem; padding: .125rem 0;">
                    <span style="white-space: nowrap; opacity: .7;">{{ date('d.m.Y', strtotime($d->eingangsdatum)) }}</span>
                    @if ($url = \App\Filament\Querverweise::dokument($d->id))
                        <a href="{{ $url }}" style="text-decoration: underline;">{{ $d->titel }}</a>
                    @else
                        <span>{{ $d->titel }}</span>
                    @endif
                    <span style="opacity: .7;">{{ $d->art ?? 'noch nicht klassifiziert' }}</span>
                </div>
            @empty
                <p style="opacity: .7;">Keine abgelegt.</p>
            @endforelse
        </x-filament::section>
    @endif
    </div>
    </div>
    @endif

    {{-- Änderungsprotokoll zum Partner (Backlog 3, Teil B); nur mit dem Recht „Protokoll sehen“ --}}
    @if (array_key_exists('aenderungen', $reiterliste))
    <div x-show="reiter === 'aenderungen'" @if ($reiter !== 'aenderungen') style="display: none;" @endif>
        @include('filament.seiten.partner-aenderungen')
    </div>
    @endif

    </div>
</x-filament-panels::page>

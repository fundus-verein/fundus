{{--
    Einrichtung nach Themen (App\Filament\Seiten\Verwaltung\Einrichtung, App\Vereinsparameter\Themen): links die Themen, rechts
    die Werte je Gruppe. „Bearbeiten“ öffnet die ganze Gruppe in einem Formular, der Stift einen einzelnen Wert.
--}}
@php($darf = \Illuminate\Support\Facades\Gate::allows(\App\Zugang\Recht::VereinsparameterAendern->value))
<div class="ein-rahmen">
    <nav class="ein-themen" aria-label="Themen">
        <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass" class="ein-suche">
            <x-filament::input type="search" wire:model.live.debounce.200ms="suche" placeholder="Alle Werte durchsuchen" aria-label="Alle Werte durchsuchen" />
        </x-filament::input.wrapper>
        @foreach ([...$themen, 'alle' => ['titel' => 'Alle Werte', 'symbol' => 'heroicon-o-table-cells']] as $schluessel => $t)
            @php($z = $zahlen[$schluessel] ?? ['fehlt' => 0, 'antraege' => 0, 'anzahl' => 0])
            <button type="button" wire:click="$set('reiter', '{{ $schluessel }}')" @class(['ein-thema', 'ein-gewaehlt' => ! $suchend && $reiter === $schluessel])
                    @if (! $suchend && $reiter === $schluessel) aria-current="page" @endif>
                <x-filament::icon :icon="$t['symbol']" class="ein-symbol" />
                <span>{{ $t['titel'] }}</span>
                @if ($z['antraege'] > 0)
                    <x-filament::badge size="sm" color="warning" tooltip="Offene Anträge">{{ $z['antraege'] }}</x-filament::badge>
                @elseif ($z['fehlt'] > 0)
                    <x-filament::badge size="sm" color="danger" tooltip="Pflichtwerte ohne Wert">{{ $z['fehlt'] }}</x-filament::badge>
                @endif
            </button>
        @endforeach
    </nav>

    @if ($reiter !== 'alle' || $suchend)
        <div class="ein-werte">
            @if (! $suchend)
                <div class="ein-kopf">
                    <h2>{{ $themen[$reiter]['titel'] }}</h2>
                    <div class="ein-filter" role="group" aria-label="Anzeigen">
                        @foreach (['' => 'Alle', 'fehlt' => 'Fehlt noch', 'abweichend' => 'Vom Standard abweichend'] as $wert => $text)
                            <button type="button" wire:click="$set('nur', '{{ $wert }}')" @class(['ein-gewaehlt' => $this->nur === $wert])>{{ $text }}</button>
                        @endforeach
                    </div>
                </div>
            @endif
            @if ($ki !== null)
                <div style="margin-bottom: .6rem;">@include('filament.teile.ki-dienst-stand', ['stand' => $ki])</div>
            @endif
            @if (($adressen ?? null) !== null)
                <div style="margin-bottom: .6rem;">@include('filament.teile.adressverzeichnis-stand', ['stand' => $adressen])</div>
            @endif
            @forelse ($gruppen as $gruppe => $zeilen)
                @php($thema = \App\Vereinsparameter\Themen::themaVon($gruppe))
                @php($g = $themen[$thema]['gruppen'][$gruppe] ?? ['titel' => 'Weitere', 'hinweis' => '', 'schalter' => null, 'selten' => false])
                @php($istAus = $g['schalter'] !== null && in_array($g['schalter'], $aus, true))
                <section class="ein-gruppe" wire:key="gruppe-{{ $gruppe }}">
                    @if ($istAus && ! $suchend)
                        <p class="ein-aus"><strong>{{ $g['titel'] }}</strong> ist ausgeschaltet.
                            <button type="button" wire:click="$set('reiter', 'funktionen')">Funktionen an/aus</button></p>
                    @else
                        <details @if (! $g['selten'] || $suchend || $this->nur !== '') open @endif>
                            <summary>
                                <span class="ein-titel">{{ $suchend ? \App\Vereinsparameter\Themen::pfad($gruppe) : $g['titel'] }}</span>
                                @if ($g['hinweis'] !== '')<span class="ein-hinweis">{{ $g['hinweis'] }}</span>@endif
                                @if ($darf && count($zeilen) > 1)
                                    <x-filament::button size="xs" color="gray" icon="heroicon-o-pencil-square" class="ein-bearbeiten"
                                        wire:click.prevent="mountAction('werte', {{ \Illuminate\Support\Js::from(['titel' => $g['titel'], 'gruppen' => [$gruppe]]) }})">Bearbeiten</x-filament::button>
                                @endif
                            </summary>
                            <dl>
                                @foreach ($zeilen as $z)
                                    <div class="ein-zeile" wire:key="wert-{{ $z['schluessel'] }}">
                                        <dt>{{ $z['bezeichnung'] }}
                                            <span x-data x-tooltip="{ content: @js($z['erklaerung']), theme: $store.theme }" class="ein-info"><x-filament::icon icon="heroicon-o-information-circle" /></span>
                                        </dt>
                                        <dd>
                                            <span @class(['ein-wert', 'ein-leer' => $z['wert_roh'] === null, 'ein-fehlt' => $z['fehlt']])>{{ \Illuminate\Support\Str::limit($z['wert'], 260) }}</span>
                                            @if ($z['eigener'])<span class="ein-neben" title="{{ $z['herkunft'] }}">seit {{ date('d.m.Y', strtotime($z['ab'])) }}</span>@endif
                                            @if ($z['geplant'])<span class="ein-neben ein-geplant">{{ $z['geplant'] }}</span>@endif
                                            @if ($z['antrag'])
                                                <span class="ein-antrag">Offener Antrag: {{ $z['antrag'] }}
                                                    {{ ($this->umsetzenAction)(['schluessel' => $z['schluessel']]) }}
                                                    {{ ($this->ablehnenAction)(['schluessel' => $z['schluessel']]) }}
                                                    {{ ($this->zurueckziehenAction)(['schluessel' => $z['schluessel']]) }}
                                                </span>
                                            @endif
                                        </dd>
                                        <div class="ein-knoepfe">
                                            @if ($darf && $z['antrag'] === null)
                                                <x-filament::icon-button icon="heroicon-o-pencil" size="sm" color="gray" label="{{ $z['bezeichnung'] }} ändern" tooltip="Ändern"
                                                    wire:click="mountAction('wert', {{ \Illuminate\Support\Js::from(['schluessel' => $z['schluessel']]) }})" />
                                            @endif
                                            <x-filament::icon-button icon="heroicon-o-clock" size="sm" color="gray" label="Verlauf: {{ $z['bezeichnung'] }}" tooltip="Verlauf"
                                                wire:click="mountAction('wertVerlauf', {{ \Illuminate\Support\Js::from(['schluessel' => $z['schluessel']]) }})" />
                                        </div>
                                    </div>
                                @endforeach
                            </dl>
                        </details>
                    @endif
                </section>
            @empty
                <p class="ein-nichts">{{ $suchend ? 'Kein Wert passt zur Suche.' : ($this->nur === 'fehlt' ? 'In diesem Thema fehlt nichts.' : 'In diesem Thema weicht nichts vom Standard ab.') }}</p>
            @endforelse
        </div>
    @endif
</div>
{{-- Die Dialoge zeichnet sonst die Tabelle; in den Themen ist sie ausgeblendet --}}
@if ($reiter !== 'alle')
    <x-filament-actions::modals />
@endif

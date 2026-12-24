{{--
    Eine Zeile im Kopf einer Spalte mit Spaltenfilter: Beschriftung (mit Sortierknopf) und Trichter.
    Bei zweizeiligen Zellen (App\Filament\Tabelle\Spalte::zweizeilig) steht darunter eine zweite
    Zeile für die untere Spalte ($unten = true), mit eigenem Trichter.
--}}
@php
    use Filament\Support\Icons\Heroicon;

    $name = $column->getName();
    $sortiert = $sortiertNach === $name;
@endphp
    <span @class(['fu-spaltenfilter-kopf', 'fu-kopf-unten' => $unten ?? false])>
        @if ($sortierbar)
            <button type="button" wire:click="sortTable('{{ $name }}')" class="fi-ta-header-cell-sort-btn">
                {{ $column->getLabel() }}
                {{ \Filament\Support\generate_icon_html(($sortiert && $richtung === 'asc') ? Heroicon::ChevronUp : Heroicon::ChevronDown) }}
            </button>
        @else
            <span>{{ $column->getLabel() }}</span>
        @endif

        @if ($filter !== null)
        <span
            x-data="fundusSpaltenfilter(@js([
                'spalte' => $name,
                'art' => $filter->art,
                'sortierbar' => $sortierbar,
                'zustand' => $zustand,
            ]))"
            wire:key="spaltenfilter-{{ $name }}-{{ md5(json_encode($zustand)) }}"
            x-on:keydown.escape.window="offen = false"
        >
            <button
                type="button"
                x-ref="knopf"
                x-on:click.stop="umschalten()"
                @class(['fu-trichter', 'fu-trichter-aktiv' => $zustand['aktiv']])
                title="{{ $zustand['aktiv'] ? 'Gefiltert: Filter ändern' : 'Filtern' }}"
                aria-label="Spalte {{ $column->getLabel() }} filtern"
            >
                <svg viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M3 4a1 1 0 0 1 1-1h12a1 1 0 0 1 .8 1.6L12 10.5V16a1 1 0 0 1-1.45.9l-2-1A1 1 0 0 1 8 15v-4.5L3.2 4.6A1 1 0 0 1 3 4z"/></svg>
            </button>

            <template x-teleport="body">
                <div
                    x-show="offen"
                    x-cloak
                    x-on:click.outside="if (! $refs.knopf.contains($event.target)) offen = false"
                    x-bind:style="`left: ${links}px; top: ${oben}px`"
                    class="fu-spaltenfilter"
                    role="dialog"
                    aria-label="Filter {{ $column->getLabel() }}"
                >
                    <template x-if="sortierbar">
                        <div>
                            <button type="button" class="fu-zeile" x-on:click="sortieren('asc')">↑ Aufsteigend sortieren</button>
                            <button type="button" class="fu-zeile" x-on:click="sortieren('desc')">↓ Absteigend sortieren</button>
                            <div class="fu-trenner"></div>
                        </div>
                    </template>
                    <template x-if="zustand.aktiv">
                        <div>
                            <button type="button" class="fu-zeile" x-on:click="entfernen()">✕ Filter dieser Spalte entfernen</button>
                            <div class="fu-trenner"></div>
                        </div>
                    </template>

                    {{-- Häkchenliste --}}
                    <template x-if="art === 'werte'">
                        <div>
                            <div class="fu-feld"><input type="search" x-model="suche" placeholder="Werte suchen …" aria-label="Werte suchen"></div>
                            <div class="fu-liste">
                                <label class="fu-zeile">
                                    <input type="checkbox" x-bind:checked="alleSichtbarenAn()" x-on:change="alleSichtbaren($event.target.checked)">
                                    <span x-text="suche === '' ? '(Alle auswählen)' : '(Alle Suchergebnisse)'"></span>
                                </label>
                                <template x-for="w in sichtbar()" x-bind:key="w.wert">
                                    <label class="fu-zeile">
                                        <input type="checkbox" x-bind:value="w.wert" x-model="auswahl">
                                        <span x-text="w.text" x-bind:class="w.anzahl === 0 && 'fu-grau'"></span>
                                        <span class="fu-anzahl" x-text="w.anzahl"></span>
                                    </label>
                                </template>
                            </div>
                        </div>
                    </template>

                    {{-- Suchfeld „enthält“ mit Vorschau --}}
                    <template x-if="art === 'text'">
                        <div>
                            <div class="fu-feld">
                                <input type="search" x-model="text" x-on:input.debounce.200ms="laden()" x-on:keydown.enter.prevent="anwenden()"
                                    placeholder="enthält …" aria-label="enthält">
                            </div>
                            <div class="fu-liste">
                                <template x-if="zustand.leerWaehlbar">
                                    <label class="fu-zeile">
                                        <input type="checkbox" x-model="leer">
                                        <span>(leer): nur ohne Angabe</span>
                                        <span class="fu-anzahl" x-text="leerAnzahl"></span>
                                    </label>
                                </template>
                                <template x-for="w in werte" x-bind:key="w.wert">
                                    <button type="button" class="fu-zeile" x-on:click="text = w.wert; laden()" title="Diesen Wert übernehmen">
                                        <span x-text="w.text"></span>
                                        <span class="fu-anzahl" x-text="w.anzahl"></span>
                                    </button>
                                </template>
                                <div class="fu-zeile fu-grau" x-show="weitere > 0" x-text="`… und ${weitere} weitere`"></div>
                            </div>
                        </div>
                    </template>

                    {{-- Jahr von–bis --}}
                    <template x-if="art === 'jahre'">
                        <div>
                            <div class="fu-feld fu-jahre">
                                <label>von <select x-model="ab"><option value="">–</option><template x-for="w in werte" x-bind:key="w.wert"><option x-bind:value="w.wert" x-text="w.text" x-bind:selected="w.wert == ab"></option></template></select></label>
                                <label>bis <select x-model="bis"><option value="">–</option><template x-for="w in werte" x-bind:key="w.wert"><option x-bind:value="w.wert" x-text="w.text" x-bind:selected="w.wert == bis"></option></template></select></label>
                            </div>
                            <div class="fu-liste">
                                <template x-for="w in werte" x-bind:key="w.wert">
                                    <button type="button" class="fu-zeile" x-on:click="ab = w.wert; bis = w.wert" title="Nur dieses Jahr">
                                        <span x-text="w.text"></span>
                                        <span class="fu-anzahl" x-text="w.anzahl"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                    </template>

                    <div class="fu-grau fu-zeile" x-show="laedt">Lade …</div>
                    <div class="fu-trenner"></div>
                    <div class="fu-fuss">
                        <button type="button" class="fu-knopf" x-on:click="offen = false">Abbrechen</button>
                        <button type="button" class="fu-knopf fu-knopf-ok" x-on:click="anwenden()" x-bind:disabled="art === 'werte' && auswahl.length === 0">OK</button>
                    </div>
                </div>
            </template>
        </span>
        @endif
    </span>

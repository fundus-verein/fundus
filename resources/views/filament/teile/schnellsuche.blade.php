{{--
    Schnellsuche nach Personen oben in der Seitenleiste (App\Filament\Schnellsuche, 28.11.2026).
    Strg+K fokussiert das Feld (resources/js/tastatur.js, sucht #fu-schnellsuche). Hier: ↑/↓ wählen einen Treffer,
    Enter öffnet ihn (ohne Auswahl den ersten), Esc leert das Feld. Bei eingeklappter Seitenleiste ausgeblendet;
    Strg+K klappt sie dann auf. Die Treffer stehen im Fluss unter dem Feld, nicht als schwebendes Menü, damit nichts
    die Navigation überdeckt.
--}}
<div
    class="fu-schnellsuche {{ $ort === 'titel' ? 'fu-schnellsuche-titel' : 'fu-schnellsuche-leiste' }}"
    x-data="{
        aktiv: 0,
        offen: false,
        treffer() { return [...$el.querySelectorAll('[data-fu-treffer]')]; },
        weiter(schritt) {
            const liste = this.treffer();
            if (liste.length === 0) { return; }
            this.aktiv = (this.aktiv + schritt + liste.length) % liste.length;
            liste[this.aktiv].scrollIntoView({ block: 'nearest' });
        },
        oeffnen() { this.treffer()[this.aktiv]?.click(); },
        leeren() {
            if ($wire.suche === '') { $refs.feld.blur(); return; }
            $wire.set('suche', '');
            this.aktiv = 0;
        },
    }"
    @if ($ort !== 'titel') x-show="$store.sidebar.isOpen" @endif
    x-on:focusin="offen = true"
    x-on:focusout="offen = $el.contains($event.relatedTarget)"
>
    <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass" class="fu-schnellsuche-feld">
        <x-filament::input
            id="{{ $id }}"
            type="search"
            x-ref="feld"
            wire:model.live.debounce.200ms="suche"
            x-on:input="aktiv = 0"
            x-on:keydown.down.prevent="weiter(1)"
            x-on:keydown.up.prevent="weiter(-1)"
            x-on:keydown.enter.prevent="oeffnen()"
            x-on:keydown.escape.stop="leeren()"
            placeholder="Person suchen"
            title="Person suchen (Strg+K)"
            autocomplete="off"
            spellcheck="false"
            role="combobox"
            aria-label="Person suchen: Name, Partner- oder Mitgliedsnummer, E-Mail{{ \Illuminate\Support\Facades\Gate::allows(\App\Zugang\Recht::BankdatenSehen->value) ? ', IBAN-Ende' : '' }}"
            aria-keyshortcuts="Control+K"
            aria-controls="{{ $id }}-treffer"
            aria-autocomplete="list"
            x-bind:aria-expanded="offen && {{ $gesucht ? 'true' : 'false' }}"
            x-bind:aria-activedescendant="offen && treffer()[aktiv] ? treffer()[aktiv].id : null"
        />
    </x-filament::input.wrapper>

    @if ($gesucht)
        <ul id="{{ $id }}-treffer" role="listbox" aria-label="Gefundene Personen" class="fu-schnellsuche-treffer" x-show="offen">
            @forelse ($treffer as $i => $t)
                <li role="presentation" wire:key="schnellsuche-{{ $t['id'] }}">
                    <a
                        {{-- im SPA-Modus mit wire:navigate (App\Filament\Seitenwechsel) --}}
                        {{ \Filament\Support\generate_href_html($t['url']) }}
                        id="{{ $id }}-{{ $i }}"
                        role="option"
                        tabindex="-1"
                        data-fu-treffer
                        x-bind:aria-selected="aktiv === {{ $i }}"
                        x-bind:class="{ 'fu-aktiv': aktiv === {{ $i }} }"
                        x-on:mouseenter="aktiv = {{ $i }}"
                    >
                        <span class="fu-schnellsuche-name">{{ $t['name'] }}</span>
                        <span class="fu-schnellsuche-zusatz">{{ implode(' · ', array_filter(['Nr. '.$t['nummer'], $t['mitgliedsnummer'] !== null ? 'Mitgl. '.$t['mitgliedsnummer'] : null, $t['ort'], $t['hinweis']])) }}</span>
                    </a>
                </li>
            @empty
                <li class="fu-schnellsuche-leer">Keine Person gefunden.</li>
            @endforelse
        </ul>
    @endif
</div>
<style>
    .fu-schnellsuche { padding: 0 0 .5rem; }
    .fu-schnellsuche input[type="search"]::-webkit-search-cancel-button { display: none; }
    .fu-schnellsuche-treffer { margin-top: .25rem; max-height: 18rem; overflow-y: auto; border: 1px solid var(--gray-200); border-radius: .5rem; background: white; font-size: .8125rem; }
    .dark .fu-schnellsuche-treffer { border-color: var(--gray-700); background: var(--gray-900); }
    .fu-schnellsuche-treffer a { display: block; padding: .3rem .5rem; line-height: 1.25; }
    .fu-schnellsuche-treffer a.fu-aktiv { background: var(--primary-50); outline: 2px solid var(--primary-600); outline-offset: -2px; }
    .dark .fu-schnellsuche-treffer a.fu-aktiv { background: color-mix(in srgb, var(--primary-500) 15%, transparent); }
    .fu-schnellsuche-name { display: block; font-weight: 500; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .fu-schnellsuche-zusatz { display: block; font-size: .75rem; color: var(--gray-500); }
    .fu-schnellsuche-leer { padding: .4rem .5rem; color: var(--gray-500); }
</style>

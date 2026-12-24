{{--
    Suchfeld mit Vorschlägen beim Tippen (App\Filament\Adresssuche, Fachkonzept 18.7).

    Ablauf im Browser (Alpine):
      1. Tippen ändert nur den Text im Feld (kein Neuaufbau des Dialogs).
      2. Nach kurzer Tipp-Pause fragt das Feld die Methode vorschlaegeFuerJs() auf dem Server.
         Kommt in der Zwischenzeit eine neuere Eingabe, wird die ältere Antwort verworfen.
      3. Pfeiltasten wählen in der Liste, Enter oder Klick übernimmt, Escape schließt.
      4. Übernehmen lässt den Text des Vorschlags im Feld stehen und schickt seine Felder als
         JSON an das versteckte Nachbarfeld (getWahlFeld()); der Server verteilt sie auf
         Straße, PLZ, Ort … und markiert diese Felder farbig.

    Die Liste liegt über den folgenden Feldern (absolut positioniert): kein Verschieben des
    Dialogs, kein Scrollen (UI-Leitbild 1366×768).
--}}
@php
    $statePath = $getStatePath();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        x-data="{
            text: $wire.$entangle(@js($statePath)),
            treffer: [],
            markiert: -1,
            offen: false,
            laedt: false,
            anfrage: 0,
            async suchen() {
                const suche = (this.text ?? '').trim()
                const nummer = ++this.anfrage
                if (suche.length < {{ \App\Filament\Adresssuche::MINDESTLAENGE }}) {
                    this.treffer = []; this.offen = false; return
                }
                this.laedt = true
                const ergebnis = await $callSchemaComponentMethod('vorschlaegeFuerJs', { suche }, { async: true })
                if (nummer !== this.anfrage) return
                this.laedt = false
                this.treffer = Array.isArray(ergebnis) ? ergebnis : []
                this.markiert = this.treffer.length ? 0 : -1
                this.offen = true
            },
            weiter(schritt) {
                if (! this.offen || ! this.treffer.length) return
                this.markiert = (this.markiert + schritt + this.treffer.length) % this.treffer.length
            },
            waehlen(i) {
                const vorschlag = this.treffer[i]
                if (! vorschlag) return
                this.offen = false
                this.anfrage++
                this.text = vorschlag.text
                // Ins Nachbarfeld adresswahl (live), nicht in dieses: sonst stünde kurz JSON im Feld.
                $set(@js($getWahlFeld()), JSON.stringify({ felder: vorschlag.felder, text: vorschlag.text }), false, true)
            },
        }"
        x-on:click.outside="offen = false"
        class="fi-adresssuche"
    >
        <x-filament::input.wrapper :valid="! $errors->has($statePath)">
            <x-filament::input
                type="text"
                autocomplete="off"
                :id="$getId()"
                :placeholder="$getPlaceholder()"
                x-model="text"
                x-on:input.debounce.200ms="suchen()"
                x-on:focus="treffer.length && (offen = true)"
                x-on:keydown.arrow-down.prevent="weiter(1)"
                x-on:keydown.arrow-up.prevent="weiter(-1)"
                x-on:keydown.enter="if (offen && markiert >= 0) { $event.preventDefault(); waehlen(markiert) }"
                x-on:keydown.escape="offen && ($event.stopPropagation(), offen = false)"
                role="combobox"
                x-bind:aria-expanded="offen"
            />
        </x-filament::input.wrapper>
        <x-filament::loading-indicator x-show="laedt" x-cloak class="fi-adresssuche-laedt" />

        <ul x-show="offen" x-cloak role="listbox" class="fi-adresssuche-liste">
            <template x-for="(vorschlag, i) in treffer" :key="i">
                <li
                    role="option"
                    x-text="vorschlag.text"
                    x-bind:aria-selected="i === markiert"
                    x-bind:class="{ 'fi-markiert': i === markiert }"
                    x-on:mouseenter="markiert = i"
                    x-on:mousedown.prevent="waehlen(i)"
                ></li>
            </template>
            <li x-show="! treffer.length" class="fi-leer">
                Kein Treffer. Die Anschrift kann trotzdem frei eingegeben werden.
            </li>
        </ul>
    </div>

    {{-- Felder, die ein Vorschlag gefüllt hat, markiert die allgemeine Änderungsmarkierung
         (filament.teile.geaendert): Sie weichen ja vom Ausgangswert ab. 18.11.2026: nur eine Farbe. --}}
    <style>
        .fi-adresssuche { position: relative; }
        .fi-adresssuche-laedt { position: absolute; right: 0.75rem; top: 50%; transform: translateY(-50%); width: 1rem; height: 1rem; color: var(--gray-400); }
        .fi-adresssuche-liste {
            position: absolute; z-index: 30; left: 0; right: 0; margin-top: 0.25rem;
            max-height: 12rem; overflow-y: auto; padding-block: 0.25rem;
            background: var(--color-white); border-radius: 0.5rem;
            box-shadow: 0 4px 12px rgb(0 0 0 / 0.15); outline: 1px solid rgb(0 0 0 / 0.08);
            font-size: 0.875rem;
        }
        .fi-adresssuche-liste li { padding: 0.3rem 0.75rem; cursor: pointer; }
        .fi-adresssuche-liste li.fi-markiert { background: var(--primary-50); }
        .fi-adresssuche-liste li.fi-leer { cursor: default; color: var(--gray-500); }
        .dark .fi-adresssuche-liste { background: var(--gray-900); outline-color: rgb(255 255 255 / 0.1); }
        .dark .fi-adresssuche-liste li.fi-markiert { background: rgb(255 255 255 / 0.06); }
    </style>
</x-dynamic-component>

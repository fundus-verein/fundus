{{--
    Textfeld mit schmaler Werkzeugleiste (App\Filament\Markdownfeld, resources/js/verwaltung.js). Die Knöpfe sind nicht
    per Tab erreichbar, damit Tab von Feld zu Feld springt (20.11.2026); Tastenkürzel stehen im Tooltip.
--}}
@php
    $pfad = $getStatePath();
    $gesperrt = $isDisabled() || $isReadOnly();
    $knoepfe = [
        ['fett', 'Fett (Strg+B)', '<b>F</b>'], ['kursiv', 'Kursiv (Strg+I)', '<i>K</i>'], ['titel', 'Überschrift', 'H'],
        ['punkte', 'Liste', '•&thinsp;—'], ['zahlen', 'Nummerierte Liste', '1.&thinsp;—'],
    ];
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <x-filament::input.wrapper :valid="! $errors->has($pfad)" :disabled="$gesperrt" class="md-feld">
        <div wire:ignore wire:key="{{ $getLivewireKey() }}.markdown" data-markdownfeld
             x-data="markdownfeld({
                 zustand: $wire.{{ $applyStateBindingModifiers("\$entangle('{$pfad}')") }},
                 beschriftung: @js(strip_tags((string) $getLabel())),
                 gesperrt: @js($gesperrt),
             })"
             x-on:md-einfuegen="einfuegen($event.detail)">
            <div class="md-leiste" x-cloak x-show="bereit">
                @foreach ($knoepfe as [$befehl, $titel, $zeichen])
                    <button type="button" tabindex="-1" title="{{ $titel }}" aria-label="{{ $titel }}" x-show="! quelltext"
                            x-on:mousedown.prevent x-on:click="tun('{{ $befehl }}')" x-bind:class="{ 'md-an': aktiv.{{ $befehl }} }">{!! $zeichen !!}</button>
                @endforeach
                <button type="button" tabindex="-1" title="Link" aria-label="Link" x-show="! quelltext" x-on:mousedown.prevent x-on:click="linkFragen()" x-bind:class="{ 'md-an': aktiv.link }"><u>Link</u></button>
                <button type="button" tabindex="-1" title="Rückgängig (Strg+Z)" aria-label="Rückgängig" x-show="! quelltext" x-on:mousedown.prevent x-on:click="tun('zurueck')">↶</button>
                <button type="button" tabindex="-1" title="Wiederholen (Strg+Y)" aria-label="Wiederholen" x-show="! quelltext" x-on:mousedown.prevent x-on:click="tun('vor')">↷</button>
                <span class="md-hinweis" x-text="hinweis"></span>
                <button type="button" tabindex="-1" class="md-quelle" x-bind:class="{ 'md-an': quelltext }" x-on:click="umschalten()"
                        title="Zwischen Ansicht und Markdown-Quelltext wechseln">Markdown</button>
            </div>
            <div class="md-link" x-cloak x-show="linkOffen">
                <input type="url" x-ref="adresse" x-model="adresse" aria-label="Adresse des Links" placeholder="https://…"
                       x-on:keydown.enter.prevent="linkSetzen()" x-on:keydown.escape.stop="linkOffen = false">
                <button type="button" x-on:click="linkSetzen()">Übernehmen</button>
                <button type="button" x-on:click="linkSetzen(true)">Entfernen</button>
            </div>
            <div x-ref="flaeche" class="md-flaeche" style="--md-zeilen: {{ $getRows() ?? 5 }}" x-cloak x-show="! quelltext"></div>
            <textarea x-ref="quelle" x-model="zustand" x-show="quelltext" id="{{ $getId() }}" rows="{{ $getRows() ?? 5 }}"
                      aria-label="{{ strip_tags((string) $getLabel()) }}" @if ($m = $getMaxLength()) maxlength="{{ $m }}" @endif
                      @disabled($gesperrt) class="fi-input md-quelltext"></textarea>
        </div>
    </x-filament::input.wrapper>
</x-dynamic-component>

{{-- Linke Spalte der Seite „Texte“, gebaut wie die Einrichtung: Suche, Schalter, Themen (App\Kommunikation\Textthemen) --}}
<nav class="ein-themen" aria-label="Themen">
    <x-filament::input.wrapper prefix-icon="heroicon-m-magnifying-glass" class="ein-suche">
        <x-filament::input type="search" wire:model.live.debounce.200ms="suche" placeholder="Texte durchsuchen" aria-label="Texte durchsuchen" />
    </x-filament::input.wrapper>
    <div class="ein-filter texte-filter" role="group" aria-label="Anzeigen">
        @foreach (['' => 'Alle', 'eigen' => 'Eigene', 'geaendert' => 'Geänderte'] as $wert => $text)
            <button type="button" wire:click="$set('herkunft', '{{ $wert }}')" aria-pressed="{{ $herkunft === $wert ? 'true' : 'false' }}" @class(['ein-gewaehlt' => $herkunft === $wert])
                    title="{{ ['' => 'Alle Texte', 'eigen' => 'Vom Verein selbst geschrieben', 'geaendert' => 'Mustertext oder Text der Software, vom Verein geändert'][$wert] }}">{{ $text }}</button>
        @endforeach
    </div>
    @foreach ($themen as $schluessel => $titel)
        <button type="button" wire:click="$set('thema', '{{ $schluessel }}')" @class(['ein-thema', 'ein-gewaehlt' => $thema === $schluessel]) @if ($thema === $schluessel) aria-current="page" @endif>
            <x-filament::icon :icon="$symbole[$schluessel] ?? 'heroicon-o-table-cells'" class="ein-symbol" />
            <span>{{ $titel }}</span>
        </button>
    @endforeach
    @if ($schalterZeigen)
        {{-- Schalter statt Filtermenü: ein Klick, der Zustand ist zu sehen --}}
        <label class="ein-schalter"><x-filament::toggle state="$wire.$entangle('meine').live" /> <span>Nur Texte, die ich ändern darf</span></label>
    @endif
</nav>

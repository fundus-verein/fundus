{{--
    (?) neben dem Seitentitel und das Seitenpanel mit dem Handbuch-Abschnitt (App\Filament\Handbuchhilfe, 26.11.2026).
    Kein Tab-Stopp; F1 öffnet es mit der Tastatur. Der Inhalt kommt erst beim Öffnen.
--}}
<div class="fu-hilfe" x-data="{}"
      x-on:keydown.f1.window.prevent="$dispatch('open-modal', { id: 'fu-handbuch-hilfe' }); $wire.laden()">
    @if ($zeigen)
        <button type="button" tabindex="-1" class="fu-hilfe-knopf"
                aria-label="Hilfe zu dieser Seite"
                x-tooltip="{ content: 'Hilfe zu dieser Seite', theme: $store.theme }"
                x-on:click="$dispatch('open-modal', { id: 'fu-handbuch-hilfe' }); $wire.laden()">
            {{ \Filament\Support\generate_icon_html('heroicon-o-question-mark-circle') }}
        </button>

        <x-filament::modal id="fu-handbuch-hilfe" slide-over width="md" sticky-header sticky-footer
            :eyebrow="'Handbuch › '.$kapiteltitel" :heading="$abschnitt !== '' ? $abschnitt : $kapiteltitel"
            class="fu-handbuch-panel">
            <div wire:loading.flex wire:target="laden" class="fu-hilfe-laden">
                <x-filament::loading-indicator class="h-5 w-5" /> Handbuch wird geladen …
            </div>
            <div class="hb-text fu-handbuch-inhalt" wire:loading.remove wire:target="laden">
                {!! $html !!}
            </div>

            <x-slot name="footer">
                <div class="fu-hilfe-fuss">
                    <x-filament::button tag="a" :href="$fenster" target="_blank" rel="noopener" color="gray" size="sm"
                        icon="heroicon-o-arrow-top-right-on-square">
                        Im eigenen Fenster
                    </x-filament::button>
                    @if ($ganz)
                        <x-filament::button color="gray" size="sm" wire:click="ganzesKapitel(false)" icon="heroicon-o-arrows-pointing-in">
                            Nur dieser Abschnitt
                        </x-filament::button>
                    @else
                        <x-filament::button color="gray" size="sm" wire:click="ganzesKapitel" icon="heroicon-o-book-open">
                            Ganzes Kapitel
                        </x-filament::button>
                    @endif
                </div>
            </x-slot>
        </x-filament::modal>
    @endif
</div>

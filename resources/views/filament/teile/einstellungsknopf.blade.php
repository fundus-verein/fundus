{{--
    Zahnrad-Menü am Ende der Reiterleiste (App\Filament\Einstellungsknopf, 26.11.2026). Der Auslöser sieht aus
    wie ein Reiter; bei schmalem Fenster (1024 px) steht nur das Symbol da, sonst dazu „Einstellungen“
    (kompakt.blade.php, .fu-zahnrad-text). Ist eine der Listen offen, ist er hervorgehoben wie ein aktiver Reiter.
--}}
<div class="fu-zahnrad">
    @if ($zeigen)
        <x-filament::dropdown placement="bottom-end" width="xs" teleport>
            <x-slot name="trigger">
                <x-filament::tabs.item :active="$aktiv" icon="heroicon-o-cog-6-tooth"
                    :aria-label="'Einstellungen'.($bereich ? ' für '.$bereich : '')"
                    class="fu-zahnrad-ausloeser">
                    <span class="fu-zahnrad-text">Einstellungen</span>
                </x-filament::tabs.item>
            </x-slot>

            @if ($listen !== [])
                <x-filament::dropdown.header icon="heroicon-o-list-bullet" class="fu-zahnrad-kopf">
                    Listen {{ $bereich ? 'im Bereich '.$bereich : '' }}
                </x-filament::dropdown.header>
                <x-filament::dropdown.list>
                    @foreach ($listen as $liste)
                        <x-filament::dropdown.list.item tag="a" :href="$liste['url']"
                            :color="$liste['aktiv'] ? 'primary' : 'gray'"
                            :class="$liste['aktiv'] ? 'fu-zahnrad-aktiv' : null">
                            {{ $liste['label'] }}
                        </x-filament::dropdown.list.item>
                    @endforeach
                </x-filament::dropdown.list>
            @endif

            @if ($werte)
                <x-filament::dropdown.header icon="heroicon-o-adjustments-horizontal" class="fu-zahnrad-kopf">
                    Werte für diese Seite
                </x-filament::dropdown.header>
                <x-filament::dropdown.list>
                    <x-filament::dropdown.list.item :disabled="! $darf" :tooltip="$darf ? null : $hinweis"
                        wire:click="mountAction('einstellungen')" x-on:click="close()">
                        {{ $werteTitel }} …
                    </x-filament::dropdown.list.item>
                </x-filament::dropdown.list>
            @endif

            @if ($einrichtung)
                <x-filament::dropdown.list>
                    <x-filament::dropdown.list.item tag="a" :href="$einrichtung" icon="heroicon-o-cog-8-tooth">
                        Alle Einstellungen des Vereins …
                    </x-filament::dropdown.list.item>
                </x-filament::dropdown.list>
            @endif
        </x-filament::dropdown>

        @if ($werte)
            <x-filament-actions::modals />
        @endif
    @endif
</div>

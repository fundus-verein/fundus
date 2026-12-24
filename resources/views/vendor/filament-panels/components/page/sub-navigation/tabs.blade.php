{{--
    Eigene Fassung der Reiterleiste (Filament 5.11, Vorlage: vendor/filament/filament/resources/views/components/page/
    sub-navigation/tabs.blade.php; 26.11.2026). Abweichungen vom Original, alle mit „Fundus:“ markiert:
     1. Die Reitergruppe „Einstellungen“ (App\Filament\Reitergruppe) wird kein Menü-Reiter, sondern
     2. füllt das Zahnrad-Menü (App\Filament\Einstellungsknopf), das immer als letztes Element rechts in der Leiste steht.
     3. Die ersten neun Reiter tragen ihre Nummer für Alt+1 … Alt+9 (data-fundus-reiter, aria-keyshortcuts; die Taste wertet
        resources/js/tastatur.js aus, 28.11.2026). Gezählt wird, was sichtbar in der Leiste steht, Menü-Reiter
        (Datenschutz, Zugang) mit; das Zahnrad nicht.
    Ein Test (ReiterleisteTest) vergleicht die Prüfsumme des Originals: Ändert ein Filament-Update es, ist diese
    Fassung nachzuziehen.
--}}
@props([
    'navigation',
])

@php
    use App\Filament\Reitergruppe;
    use Illuminate\Contracts\Support\Htmlable;

    // Fundus: Seiten der Gruppe „Einstellungen“ für das Zahnrad-Menü sammeln statt als Menü-Reiter zeigen
    $einstellungen = [];
    // Fundus: Nummer des Reiters für Alt+Ziffer, nur 1 bis 9
    $reiterNr = 0;
    $tastenattribute = function () use (&$reiterNr): array {
        $reiterNr++;

        return $reiterNr <= 9 ? ['data-fundus-reiter' => $reiterNr, 'aria-keyshortcuts' => 'Alt+'.$reiterNr, 'title' => 'Alt + '.$reiterNr] : [];
    };
    foreach ($navigation as $navigationGroup) {
        if ($navigationGroup->getLabel() === Reitergruppe::Einstellungen->getLabel()) {
            foreach ($navigationGroup->getItems() as $navigationItem) {
                $einstellungen[] = ['label' => (string) $navigationItem->getLabel(), 'url' => (string) $navigationItem->getUrl(), 'aktiv' => $navigationItem->isActive()];
            }
        }
    }
@endphp

<x-filament::tabs
    :attributes="\Filament\Support\prepare_inherited_attributes($attributes)->class(['fi-page-sub-navigation-tabs'])"
>
    @foreach ($navigation as $navigationGroup)
        @php
            $navigationGroupLabel = $navigationGroup->getLabel();
            $isNavigationGroupActive = $navigationGroup->isActive();
            $navigationGroupIcon = $navigationGroup->getIcon();
            // Fundus: Alt+Ziffer für den Menü-Reiter (vorab, Blade wertet :attributes mehrfach aus)
            $reiterattribute = $navigationGroupLabel && $navigationGroupLabel !== Reitergruppe::Einstellungen->getLabel() ? $tastenattribute() : [];
        @endphp

        @if ($navigationGroupLabel === Reitergruppe::Einstellungen->getLabel())
            {{-- Fundus: steht im Zahnrad-Menü --}}
        @elseif ($navigationGroupLabel)
            <x-filament::dropdown placement="bottom-start">
                <x-slot name="trigger">
                    <x-filament::tabs.item
                        :active="$isNavigationGroupActive"
                        :icon="$navigationGroupIcon"
                        {{-- Fundus: Alt+Ziffer --}}
                        :attributes="new \Illuminate\View\ComponentAttributeBag($reiterattribute)"
                    >
                        {{ $navigationGroupLabel }}
                    </x-filament::tabs.item>
                </x-slot>

                <x-filament::dropdown.list>
                    @foreach ($navigationGroup->getItems() as $navigationItem)
                        @php
                            $navigationItemBadge = $navigationItem->getBadge();
                            $navigationItemBadgeColor = $navigationItem->getBadgeColor($navigationItemBadge);
                            $navigationItemBadgeTooltip = $navigationItem->getBadgeTooltip($navigationItemBadge);
                            $navigationItemIcon = $navigationItem->isActive() ? ($navigationItem->getActiveIcon() ?? $navigationItem->getIcon()) : $navigationItem->getIcon();
                            $navigationItemUrl = $navigationItem->getUrl();
                            $shouldNavigationItemOpenUrlInNewTab = $navigationItem->shouldOpenUrlInNewTab();
                            $navigationItemExtraAttributes = $navigationItem->getExtraAttributeBag();
                        @endphp

                        <x-filament::dropdown.list.item
                            :badge="$navigationItemBadge"
                            :badge-color="$navigationItemBadgeColor"
                            :badge-tooltip="$navigationItemBadgeTooltip"
                            :href="$navigationItemUrl"
                            :icon="$navigationItemIcon"
                            tag="a"
                            :target="$shouldNavigationItemOpenUrlInNewTab ? '_blank' : null"
                            :attributes="\Filament\Support\prepare_inherited_attributes($navigationItemExtraAttributes)"
                        >
                            {{ $navigationItem->getLabel() }}

                            @if ($navigationItemIcon instanceof Htmlable)
                                <x-slot name="icon">
                                    {{ $navigationItemIcon }}
                                </x-slot>
                            @endif
                        </x-filament::dropdown.list.item>
                    @endforeach
                </x-filament::dropdown.list>
            </x-filament::dropdown>
        @else
            @foreach ($navigationGroup->getItems() as $navigationItem)
                @php
                    $isNavigationItemActive = $navigationItem->isActive();
                    $navigationItemBadge = $navigationItem->getBadge();
                    $navigationItemBadgeColor = $navigationItem->getBadgeColor($navigationItemBadge);
                    $navigationItemBadgeTooltip = $navigationItem->getBadgeTooltip($navigationItemBadge);
                    $navigationItemIcon = $navigationItem->isActive() ? ($navigationItem->getActiveIcon() ?? $navigationItem->getIcon()) : $navigationItem->getIcon();
                    $navigationItemUrl = $navigationItem->getUrl();
                    $shouldNavigationItemOpenUrlInNewTab = $navigationItem->shouldOpenUrlInNewTab();
                    $navigationItemExtraAttributes = $navigationItem->getExtraAttributeBag();
                    // Fundus: Alt+Ziffer (vorab, Blade wertet :attributes mehrfach aus)
                    $reiterattribute = $tastenattribute();
                @endphp

                <x-filament::tabs.item
                    :active="$isNavigationItemActive"
                    :badge="$navigationItemBadge"
                    :badge-color="$navigationItemBadgeColor"
                    :badge-tooltip="$navigationItemBadgeTooltip"
                    :href="$navigationItemUrl"
                    :icon="$navigationItemIcon"
                    tag="a"
                    :target="$shouldNavigationItemOpenUrlInNewTab ? '_blank' : null"
                    {{-- Fundus: Alt+Ziffer --}}
                    :attributes="\Filament\Support\prepare_inherited_attributes($navigationItemExtraAttributes)->merge($reiterattribute)"
                >
                    {{ $navigationItem->getLabel() }}

                    @if ($navigationItemIcon instanceof Htmlable)
                        <x-slot name="icon">
                            {{ $navigationItemIcon }}
                        </x-slot>
                    @endif
                </x-filament::tabs.item>
            @endforeach
        @endif
    @endforeach

    {{-- Fundus: das Zahnrad-Menü des Bereichs, immer ganz rechts --}}
    @livewire('einstellungsknopf', ['seite' => $this::class, 'listen' => $einstellungen], key('einstellungsknopf-reiter'))
</x-filament::tabs>

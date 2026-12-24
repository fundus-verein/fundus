{{--
    Unterreiter einer Seitengruppe (App\Filament\Seiten\Mitglieder\Stammdatenpflege, App\Filament\Seiten\Start): Links ohne Neuladen (SPA-Modus, E-54),
    linksbündig wie die Reiter der Partneransicht (UI-Leitbild).
--}}
<x-filament::tabs style="justify-content: flex-start; margin-inline: 0;" :label="$beschriftung ?? 'Stammdatenpflege'">
    @foreach ($reiter as $r)
        <x-filament::tabs.item tag="a" :href="$r['url']" :spa-mode="true" :active="$r['aktiv']" :badge="$r['anzahl']">
            {{ $r['titel'] }}
        </x-filament::tabs.item>
    @endforeach
</x-filament::tabs>

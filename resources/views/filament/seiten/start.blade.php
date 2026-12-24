{{--
    Startseite (App\Filament\Seiten\Start; 1.12.2026, neu gegliedert 11.12.2026): drei Spalten.
    1. Posteingang (mit „E-Mails abrufen“), Meine Wiedervorlagen, Nächste Termine, Zuletzt bearbeitet
    2. Zu erledigen
    3. Kontenstände (mit „Umsätze abrufen“), Mitglieder, Beiträge überfällig
    Ab 1280 px nebeneinander; von 1024 bis 1279 px zwei Spalten (links 1 und 3 untereinander, rechts „Zu erledigen“),
    sonst alles untereinander. Kompakt für 1366×768 (UI-Leitbild „bessere Excel-Übersicht“).
    Erwartet: $posteingang, $mailKnopf, $konten, $bankKnopf, $bankStand, $mitglieder, $ueberfaellig, $wiedervorlagen
    (nach Gruppe), $anzahlMeine, $faellig, $darfSchreiben, $listen, $anzahlListen, $leer, $anzahlLeer, $termine,
    $kalender, $zuletzt, $alleUrl, $wann
--}}
@php
    $kachel = 'overflow-hidden rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10';
    $kopfzeile = 'flex min-h-10 items-center gap-2 border-b border-gray-200 px-3 py-1.5 text-sm font-semibold dark:border-white/10';
    $link = 'text-xs font-medium text-primary-600 dark:text-primary-400';
@endphp
<div class="fundus-start mt-3 grid grid-cols-1 items-start gap-3 lg:grid-cols-2 lg:grid-rows-[auto_1fr] xl:grid-cols-[1.15fr_1fr_0.95fr] xl:grid-rows-none">
    {{-- Spalte 1 --}}
    <div class="flex min-w-0 flex-col gap-3">
        @if ($posteingang !== null)
            <section class="{{ $kachel }}">
                <h2 class="{{ $kopfzeile }}">
                    Posteingang
                    @if ($posteingang['anzahl'] > 0)<x-filament::badge size="sm">{{ $posteingang['anzahl'] }} neu</x-filament::badge>@endif
                    <span class="ms-auto flex items-center gap-2 font-normal">{!! $mailKnopf !!}<a href="{{ $posteingang['url'] }}" wire:navigate class="{{ $link }}">Eingang →</a></span>
                </h2>
                @forelse ($posteingang['dokumente'] as $d)
                    <div class="flex items-baseline justify-between gap-2 border-t border-gray-100 px-3 py-0.5 text-sm first-of-type:border-t-0 dark:border-white/5">
                        @if ($d['url'])<a class="truncate underline decoration-gray-300 dark:decoration-gray-600" href="{{ $d['url'] }}" wire:navigate title="{{ $d['titel'] }}">{{ $d['titel'] }}</a>@else<span class="truncate" title="{{ $d['titel'] }}">{{ $d['titel'] }}</span>@endif
                        <span class="shrink-0 text-xs text-gray-400" title="Eingang per {{ $d['weg'] }}">{{ $d['datum'] }}</span>
                    </div>
                @empty
                    <p class="px-3 py-2 text-sm text-gray-500 dark:text-gray-400">Keine neuen Dokumente.</p>
                @endforelse
                @if ($posteingang['anzahl'] > count($posteingang['dokumente']))
                    <a href="{{ $posteingang['url'] }}" wire:navigate class="block border-t border-gray-100 px-3 py-1 {{ $link }} dark:border-white/5">und {{ $posteingang['anzahl'] - count($posteingang['dokumente']) }} weitere …</a>
                @else
                    <div class="h-1"></div>
                @endif
            </section>
        @endif

        {{-- Meine Wiedervorlagen --}}
        <section class="{{ $kachel }}">
            <h2 class="{{ $kopfzeile }}">
                Meine Wiedervorlagen
                @if ($faellig > 0)<x-filament::badge color="danger" size="sm">{{ $faellig }} fällig</x-filament::badge>@endif
                <a href="{{ $alleUrl }}" wire:navigate class="ms-auto text-xs font-medium text-primary-600 dark:text-primary-400">Alle ({{ $anzahlMeine }}) →</a>
            </h2>
            @forelse ($wiedervorlagen as $gruppe => $eintraege)
                <div @class(['px-3 pt-1.5 text-xs font-semibold', 'text-danger-600 dark:text-danger-400' => $gruppe === 'Überfällig', 'text-gray-500 dark:text-gray-400' => $gruppe !== 'Überfällig'])>{{ $gruppe }}</div>
                @foreach ($eintraege as $w)
                    <div class="grid grid-cols-[1rem_1fr_auto] items-center gap-2 border-t border-gray-100 px-3 py-1 first-of-type:border-t-0 dark:border-white/5" wire:key="wv-{{ $w->id }}">
                        <input type="checkbox" class="fi-checkbox-input rounded" title="Erledigt" aria-label="Erledigt: {{ $w->titel }}"
                               @disabled(! $darfSchreiben) wire:click="erledigen({{ $w->id }})" wire:loading.attr="disabled">
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium" title="{{ $w->titel }}">{{ $w->titel }}
                                @if ($w->wiederholung)<span class="text-xs font-normal text-gray-400">↻ {{ \App\Wiedervorlagen\Wiedervorlagen::WIEDERHOLUNG[$w->wiederholung] }}</span>@endif
                            </div>
                            <div class="truncate text-xs text-gray-500 dark:text-gray-400">
                                @foreach ($w->bezuege as $b){{ $b['art'] }} @if ($b['url'])<a href="{{ $b['url'] }}" wire:navigate class="text-primary-600 dark:text-primary-400">{{ $b['name'] }}</a>@else{{ $b['name'] }}@endif · @endforeach{{ $w->ist_rolle ? 'Rolle '.$w->wer : $w->wer }}
                            </div>
                        </div>
                        <div class="text-end text-xs leading-tight">
                            <div @class(['font-semibold text-danger-600 dark:text-danger-400' => $w->faellig, 'text-gray-700 dark:text-gray-300' => ! $w->faellig])>
                                {{ $w->datum === null ? '–' : ($w->datum === now()->toDateString() ? 'heute' : \Illuminate\Support\Carbon::parse($w->datum)->format('d.m.')) }}
                            </div>
                            @if ($darfSchreiben)
                                <x-filament::dropdown placement="bottom-end" teleport>
                                    <x-slot name="trigger"><button type="button" class="text-gray-500 hover:underline dark:text-gray-400">später ▾</button></x-slot>
                                    <x-filament::dropdown.list>
                                        @foreach ($wann as $schluessel => $text)
                                            <x-filament::dropdown.list.item wire:click="verschieben({{ $w->id }}, '{{ $schluessel }}')">{{ $text }}</x-filament::dropdown.list.item>
                                        @endforeach
                                    </x-filament::dropdown.list>
                                </x-filament::dropdown>
                            @endif
                        </div>
                    </div>
                @endforeach
            @empty
                <p class="px-3 py-3 text-sm text-gray-500 dark:text-gray-400">Nichts offen. Schön!</p>
            @endforelse
            @if ($darfSchreiben)
                <form wire:submit="schnellAnlegen" class="flex gap-2 border-t border-gray-200 bg-gray-50 px-3 py-2 dark:border-white/10 dark:bg-white/5">
                    <x-filament::input.wrapper class="flex-1">
                        <x-filament::input type="text" wire:model="neuTitel" placeholder="Neue Wiedervorlage … (Titel, Enter)" maxlength="200" aria-label="Neue Wiedervorlage" />
                    </x-filament::input.wrapper>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model="neuWann" aria-label="Wann">
                            @foreach ($wann as $schluessel => $text)<option value="{{ $schluessel }}">{{ $text }}</option>@endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </form>
            @endif
        </section>

        @if ($kalender !== null)
            <section class="{{ $kachel }}">
                <h2 class="{{ $kopfzeile }}">
                    Nächste Termine<a href="{{ $kalender }}" wire:navigate class="ms-auto text-xs font-medium text-primary-600 dark:text-primary-400">Kalender →</a>
                </h2>
                @forelse ($termine as $t)
                    <div class="grid grid-cols-[2.5rem_1fr] items-center gap-2 border-t border-gray-100 px-3 py-1.5 first-of-type:border-t-0 dark:border-white/5">
                        <div class="rounded-md text-center leading-tight ring-1 ring-gray-200 dark:ring-white/10">
                            <div class="text-sm font-semibold">{{ $t['tag'] }}</div><div class="text-[10px] uppercase text-gray-500">{{ $t['wochentag'] }}</div>
                        </div>
                        <div class="min-w-0">
                            <div class="truncate text-sm font-medium">@if ($t['url'] !== '')<a href="{{ $t['url'] }}" wire:navigate>{{ $t['titel'] }}</a>@else{{ $t['titel'] }}@endif</div>
                            @if ($t['zusatz'] !== '')<div class="truncate text-xs text-gray-500 dark:text-gray-400">{{ $t['zusatz'] }}</div>@endif
                        </div>
                    </div>
                @empty
                    <p class="px-3 py-2 text-sm text-gray-500 dark:text-gray-400">In den nächsten zwei Wochen nichts.</p>
                @endforelse
            </section>
        @endif
        @if ($zuletzt !== [])
            <section class="{{ $kachel }}">
                <h2 class="{{ $kopfzeile }}">Zuletzt bearbeitet</h2>
                @foreach ($zuletzt as $z)
                    <div class="flex items-baseline justify-between gap-2 px-3 py-0.5 text-sm">
                        <a class="truncate underline decoration-gray-300 dark:decoration-gray-600" href="{{ $z['url'] }}" wire:navigate title="{{ $z['art'] }}">{{ $z['name'] }}</a>
                        <span class="shrink-0 text-xs text-gray-400">{{ $z['wann'] }}</span>
                    </div>
                @endforeach
                <div class="h-1.5"></div>
            </section>
        @endif
    </div>

    {{-- Spalte 2 --}}
    <div class="min-w-0 lg:col-start-2 lg:row-span-2 xl:col-start-auto xl:row-span-1">
        {{-- Zu erledigen: nur Listen mit Einträgen, die leeren eingeklappt --}}
        <section class="{{ $kachel }}">
            <h2 class="{{ $kopfzeile }}">
                Zu erledigen
                @if ($anzahlListen > 0)<x-filament::badge size="sm">{{ $anzahlListen }} {{ $anzahlListen === 1 ? 'Liste' : 'Listen' }}</x-filament::badge>@endif
            </h2>
            <table class="fundus-arbeitslisten w-full text-sm">
                @forelse ($listen as $bereich => $gruppe)
                    <tr><th colspan="2" class="px-3 pt-1.5 text-start text-xs font-semibold text-gray-500 dark:text-gray-400">{{ $bereich }}</th></tr>
                    @foreach ($gruppe as $l)
                        <tr>
                            <td class="px-3 py-0.5"><a class="underline decoration-gray-300 dark:decoration-gray-600" href="{{ $l['url'] }}" wire:navigate>{{ $l['titel'] }}</a></td>
                            <td class="w-14 whitespace-nowrap px-3 py-0.5 text-end"><x-filament::badge size="sm" :color="str_contains($l['titel'], 'freigeben') ? 'danger' : 'gray'">{{ $l['anzahl'] }}</x-filament::badge></td>
                        </tr>
                    @endforeach
                @empty
                    <tr><td class="px-3 py-3 text-gray-500 dark:text-gray-400">In keiner Liste liegt etwas.</td></tr>
                @endforelse
            </table>
            @if ($anzahlLeer > 0)
                <details class="border-t border-gray-100 px-3 py-1.5 text-xs text-gray-500 dark:border-white/5 dark:text-gray-400">
                    <summary class="cursor-pointer">{{ $anzahlLeer }} weitere {{ $anzahlLeer === 1 ? 'Liste ist' : 'Listen sind' }} leer</summary>
                    <table class="w-full">
                        @foreach ($leer as $bereich => $gruppe)
                            <tr><th class="pt-1 text-start font-semibold">{{ $bereich }}</th></tr>
                            @foreach ($gruppe as $l)<tr><td><a class="underline decoration-gray-300" href="{{ $l['url'] }}" wire:navigate>{{ $l['titel'] }}</a></td></tr>@endforeach
                        @endforeach
                    </table>
                </details>
            @endif
        </section>
    </div>

    {{-- Spalte 3 --}}
    <div class="flex min-w-0 flex-col gap-3 lg:col-start-1 xl:col-start-auto">
        @if ($konten !== null)
            <section class="{{ $kachel }}">
                <h2 class="{{ $kopfzeile }}">Kontenstände<span class="ms-auto font-normal">{!! $bankKnopf !!}</span></h2>
                <table class="w-full text-sm">
                    @forelse ($konten['konten'] as $k)
                        <tr class="border-t border-gray-100 first:border-t-0 dark:border-white/5">
                            <td class="truncate px-3 py-0.5" title="{{ $k['art'] }}">{{ $k['bezeichnung'] }}</td>
                            <td class="whitespace-nowrap px-3 py-0.5 text-end tabular-nums">{{ $k['bestand'] }}</td>
                        </tr>
                    @empty
                        <tr><td class="px-3 py-2 text-gray-500 dark:text-gray-400">Noch kein Geldkonto angelegt.</td></tr>
                    @endforelse
                    @if (count($konten['konten']) > 1)
                        <tr class="border-t border-gray-300 font-semibold dark:border-white/20">
                            <td class="px-3 py-1">Summe</td>
                            <td class="whitespace-nowrap px-3 py-1 text-end tabular-nums">{{ $konten['summe'] }}</td>
                        </tr>
                    @endif
                </table>
                @if ($bankStand !== '')<div class="border-t border-gray-100 px-3 py-1 [&_p]:text-xs dark:border-white/5">{!! $bankStand !!}</div>@endif
            </section>
        @endif
        @if ($mitglieder !== null)
            <section class="{{ $kachel }}">
                <h2 class="{{ $kopfzeile }}">Mitglieder<a href="{{ $mitglieder['url'] }}" wire:navigate class="ms-auto {{ $link }}">Liste →</a></h2>
                <div class="px-3 py-1.5">
                    <span class="text-xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ $mitglieder['wert'] }}</span>
                    @if ($mitglieder['zusatz'])<span class="ms-1 text-xs text-primary-600 dark:text-primary-400">{{ $mitglieder['zusatz'] }}</span>@endif
                </div>
            </section>
        @endif
        @if ($ueberfaellig !== null)
            <section class="{{ $kachel }}">
                <h2 class="{{ $kopfzeile }}">Beiträge überfällig
                    @if ($ueberfaellig['url'])<a href="{{ $ueberfaellig['url'] }}" wire:navigate class="ms-auto {{ $link }}">Forderungen →</a>@endif
                </h2>
                <div class="px-3 py-1.5">
                    <span class="text-xl font-semibold tabular-nums text-gray-950 dark:text-white">{{ $ueberfaellig['wert'] }}</span>
                    @if ($ueberfaellig['personen'] > 0)<span class="ms-1 text-xs text-gray-500 dark:text-gray-400">{{ $ueberfaellig['personen'] }} {{ $ueberfaellig['personen'] === 1 ? 'Person' : 'Personen' }}</span>@endif
                </div>
            </section>
        @endif
    </div>
</div>

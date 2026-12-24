{{--
    Handbuch (App\Filament\Seiten\Handbuch): links Suche, Kapitel und Abschnitte, rechts das Kapitel aus docs/handbuch.
    Das Kapitel-HTML kommt aus App\Handbuch\Handbuch (Markdown aus dem Repository, Links und Bilder auf Fundus
    umgebogen). Gestaltung als <style> wie filament.teile.kompakt, nichts von fremden Servern; immer hell, weil die
    Screenshots hell sind.
    Auf dem Handy (unter 900 px, 27.11.2026) steht die Navigation über dem Text statt daneben: nicht mitlaufend,
    damit sie den Text beim Scrollen nicht verdeckt, und die Kapitelliste hinter dem Knopf „Inhalt“ eingeklappt. Ein
    Knopf statt <details>, weil sich ein geschlossenes <details> am Desktop nur mit ::details-content (noch nicht in
    jedem Browser) offen zeigen ließe; so bleibt die Desktopansicht unverändert.
--}}
@php
    use App\Filament\Seiten\Handbuch as Seite;
@endphp

<x-filament-panels::page>
    <style>
        .hb { display: grid; grid-template-columns: 15rem minmax(0, 1fr); gap: 1.25rem; align-items: start; }
        .hb-nav { position: sticky; top: 4rem; max-height: calc(100vh - 5rem); overflow-y: auto; font-size: .85rem; }
        .hb-inhalt-knopf { display: none; }
        @media (max-width: 900px) {
            .hb { grid-template-columns: minmax(0, 1fr); gap: .75rem; }
            .hb-nav { position: static; max-height: none; overflow: visible; }
            .hb-inhalt-knopf { display: flex; width: 100%; align-items: center; justify-content: space-between; padding: .35rem .6rem;
                border: 1px solid #d1d5db; border-radius: .375rem; background: #fff; color: #111827; font-weight: 600; }
            .hb-inhalt-knopf span:last-child { transition: transform .15s; }
            .hb-inhalt-knopf[aria-expanded="true"] span:last-child { transform: rotate(180deg); }
            .hb-liste { margin-top: .35rem; }
            .hb-liste.hb-zu { display: none; }
        }
        .hb-nav input { width: 100%; padding: .3rem .5rem; border: 1px solid #d1d5db; border-radius: .375rem; margin-bottom: .5rem; background: #fff; color: #111827; }
        .hb-nav ul { list-style: none; margin: 0; padding: 0; }
        .hb-nav li a { display: block; padding: .1rem .35rem; border-radius: .25rem; color: inherit; }
        .hb-nav li a:hover { background: rgba(13, 148, 136, .08); }
        .hb-nav .hb-k { font-weight: 600; margin-top: .3rem; }
        .hb-nav .hb-k.hb-aktiv { color: #0f766e; }
        .hb-nav .hb-a { padding-left: .9rem; opacity: .85; }
        .hb-nav .hb-a3 { padding-left: 1.6rem; opacity: .75; }
        .hb-treffer { margin-bottom: .75rem; }
        .hb-treffer li { margin-bottom: .4rem; }
        .hb-treffer small { display: block; opacity: .7; }
        /* Gestaltung des Kapiteltexts (.hb-text) steht in filament.teile.kompakt, das Seitenpanel (?) nutzt sie mit */
    </style>

    <div class="hb">
        <nav class="hb-nav" aria-label="Inhalt des Handbuchs">
            <input type="search" wire:model.live.debounce.200ms="suche" placeholder="Im Handbuch suchen …" aria-label="Im Handbuch suchen">
            @if (mb_strlen(trim($suche)) >= 3)
                <ul class="hb-treffer">
                    @forelse ($treffer as $t)
                        <li><a href="{{ Seite::getUrl(['kapitel' => $t['kapitel']]) }}#{{ $t['anker'] }}">{{ $t['titel'] }}<small>{{ $t['kapiteltitel'] }} · {{ $t['auszug'] }}</small></a></li>
                    @empty
                        <li>Nichts gefunden.</li>
                    @endforelse
                </ul>
            @endif
            <div x-data="{ offen: false }">
            <button type="button" class="hb-inhalt-knopf" x-on:click="offen = ! offen" x-bind:aria-expanded="offen ? 'true' : 'false'"
                aria-expanded="false" aria-controls="hb-liste"><span>Inhalt</span><span aria-hidden="true">▾</span></button>
            {{-- Ein Klick auf einen Abschnitt klappt die Liste auf dem Handy wieder zu, damit der Text frei ist --}}
            <ul id="hb-liste" class="hb-liste" x-bind:class="{ 'hb-zu': ! offen }" x-on:click="if ($event.target.closest('a')) offen = false">
                @foreach ($inhalt as $k)
                    <li><a class="hb-k {{ $k['kapitel'] === $aktuell ? 'hb-aktiv' : '' }}" href="{{ Seite::getUrl(['kapitel' => $k['kapitel']]) }}">{{ $k['titel'] }}</a></li>
                    @if ($k['kapitel'] === $aktuell)
                        @foreach ($k['abschnitte'] as $a)
                            <li><a class="{{ $a['ebene'] === 3 ? 'hb-a3' : 'hb-a' }}" href="#{{ $a['anker'] }}">{{ $a['titel'] }}</a></li>
                        @endforeach
                    @endif
                @endforeach
            </ul>
            </div>
        </nav>

        <article class="hb-text">
            {!! $kapitelHtml !!}
        </article>
    </div>
</x-filament-panels::page>

{{--
    Berichte › Vermögen (Fachkonzept 16): Diagramme als SVG (App\Berichte\Diagramm), darunter die Tabellen mit denselben
    Zahlen. Bänder im Sankey sind Links auf die Buchungen dahinter (Prüfpfad, 10.14), wenn die Person das Kassenbuch
    öffnen darf. Schrift und Halo der Beschriftungen folgen hell/dunkel über CSS.
--}}
@php
    use App\Filament\Querverweise;
    $zuUrl = fn (array $verweis): ?string => Querverweise::ausBericht($verweis);
@endphp
<x-filament-panels::page>
    <style>
        .fundus-diagramm { color: rgb(31 41 55); }
        .fundus-diagramm svg text { fill: currentColor; }
        .fundus-diagramm svg text.sankey-halo { stroke: rgb(255 255 255); }
        .fundus-diagramm svg text.sankey-neben { fill: rgb(107 114 128); }
        .fundus-diagramm svg a:hover .sankey-band { fill-opacity: .6; }
        .fundus-diagramm svg a:hover .wasserfall-saeule { opacity: .8; }
        .dark .fundus-diagramm { color: rgb(229 231 235); }
        .dark .fundus-diagramm svg text.sankey-halo { stroke: rgb(17 24 39); }
        .dark .fundus-diagramm svg text.sankey-neben { fill: rgb(156 163 175); }
        .dark .fundus-diagramm svg line { stroke: rgb(55 65 81); }
    </style>
    @if ($bericht === null)
        <p style="font-size: .875rem; color: rgb(107 114 128);">
            Für diesen Zeitraum gibt es hier keine Zahlen. Kassenprüferinnen und Kassenprüfer sehen nur Zeiträume innerhalb
            ihres Prüfungszeitraums. Über „Zeitraum und Filter“ lässt sich ein anderer Zeitraum wählen.
        </p>
    @else
        <p style="font-size: .8rem; color: rgb(107 114 128); margin: 0;">
            {{ $bericht->titel }} · Zeitraum {{ $bericht->zeitraum }} · {{ implode(' · ', $filter) }}
        </p>
        @if ($bericht->hinweise !== [])
            <div class="rounded-lg" style="border: 1px solid #f59e0b; background: #fffbeb; color: #78350f; padding: .5rem .75rem; font-size: .875rem;">
                <ul style="margin: 0; padding-left: 1.1rem; list-style: disc;">
                    @foreach ($bericht->hinweise as $hinweis)
                        <li>{{ $hinweis }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
        @foreach ($bericht->diagramme as $diagramm)
            <section class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10 fundus-diagramm"
                     style="padding: .5rem .75rem;">
                <h3 style="font-weight: 600; font-size: .9rem; margin: 0 0 .35rem;">{{ $diagramm->titel() }}</h3>
                {!! $diagramm->svg($zuUrl) !!}
                @if ($diagramm instanceof App\Berichte\Sankey)
                    <p style="margin: .3rem 0 0; font-size: .75rem; color: rgb(107 114 128);">
                        Breite der Bänder = Betrag. Maus über ein Band zeigt den Betrag, ein Klick die Buchungen dahinter.
                    </p>
                @elseif ($diagramm instanceof App\Berichte\Wasserfall)
                    <p style="margin: .3rem 0 0; font-size: .75rem; color: rgb(107 114 128);">
                        Jede Säule setzt am Stand davor an. Ein Klick auf Einnahmen oder Ausgaben zeigt die Buchungen dahinter.
                    </p>
                @endif
            </section>
        @endforeach
        {{-- Die Hinweise stehen schon über den Diagrammen --}}
        @include('filament.seiten.berichte.tabellen', ['bericht' => new App\Berichte\Bericht($bericht->art, $bericht->titel, $bericht->zeitraum, $bericht->tabellen)])
    @endif
</x-filament-panels::page>

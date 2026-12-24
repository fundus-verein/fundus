{{--
    Bereich Berichte › Statistik und Steuer: der Bericht als kompakte Tabellen (App\Berichte\Bericht).
    Ohne Jahr im Prüfungszeitraum steht nur ein Hinweis da.
--}}
<x-filament-panels::page>
    @if ($bericht === null)
        <p style="font-size: .875rem; color: rgb(107 114 128);">
            Für deinen Prüfungszeitraum gibt es hier keine Zahlen. Kassenprüferinnen und Kassenprüfer sehen nur die Jahre,
            für die sie bestellt sind.
        </p>
    @else
        <p style="font-size: .8rem; color: rgb(107 114 128); margin: 0;">{{ $kopfzeile ?? $bericht->titel.' · Zeitraum '.$bericht->zeitraum }}</p>
        @include('filament.seiten.berichte.tabellen', ['bericht' => $bericht])
    @endif
</x-filament-panels::page>

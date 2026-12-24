@php($du = \App\View\Components\FehlerRahmen::bereich() === 'verwaltung')
{{-- Eigener Satz aus abort(404, '…'), etwa „Die Vorschau ist abgelaufen.“; Laravels englische Texte nie zeigen --}}
@php($grund = $exception->getMessage())
@php($eigener = $grund !== '' && preg_match('/^(The |No query|Not Found|Attempt|Route )/', $grund) !== 1)
<x-fehler-rahmen titel="Seite nicht gefunden">
    @if ($eigener)
        <p class="mb-3">{{ $grund }}</p>
    @elseif ($du)
        <p class="mb-3">Unter dieser Adresse gibt es nichts (mehr). Vielleicht ist der Link veraltet oder der Eintrag wurde gelöscht.</p>
    @else
        <p class="mb-3">Unter dieser Adresse gibt es nichts (mehr). Vielleicht ist der Link veraltet, oder der Verein bietet die Seite zurzeit nicht an.</p>
    @endif
</x-fehler-rahmen>

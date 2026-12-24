@php($du = \App\View\Components\FehlerRahmen::bereich() === 'verwaltung')
<x-fehler-rahmen titel="Kein Zugriff">
    @if ($du)
        <p class="mb-3">Für diese Seite fehlt dir das Recht. Brauchst du sie für deine Aufgabe, wende dich an die Person, die Rollen vergibt.</p>
    @else
        <p class="mb-3">Diese Seite ist für Sie nicht freigegeben. Falls Sie sie über einen Link geöffnet haben, melden Sie sich bitte beim Verein.</p>
    @endif
</x-fehler-rahmen>

@php($du = \App\View\Components\FehlerRahmen::bereich() === 'verwaltung')
@php($sekunden = (int) ($exception->getHeaders()['Retry-After'] ?? 60))
@php($minuten = max(1, (int) ceil($sekunden / 60)))
@php($warten = $minuten === 1 ? 'eine Minute' : $minuten.' Minuten')
<x-fehler-rahmen titel="Zu viele Versuche">
    <p class="mb-3">
        Das waren zu viele Versuche in kurzer Zeit. Zum Schutz vor Missbrauch macht diese Seite eine kurze Pause.
        {{ $du ? 'Warte bitte '.$warten.' und versuche es dann noch einmal.' : 'Bitte warten Sie '.$warten.' und versuchen Sie es dann noch einmal.' }}
    </p>
    <p class="mb-3">{{ $du ? 'Mit „Zurück“ im Browser kommst du zu deinen Eingaben.' : 'Mit „Zurück“ im Browser kommen Sie zu Ihren Eingaben.' }}</p>
</x-fehler-rahmen>

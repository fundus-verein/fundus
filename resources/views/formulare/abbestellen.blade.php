{{-- Abmeldelink aus einer E-Mail (Fachkonzept 11.3): erst der Knopf meldet ab, nicht schon der Aufruf des Links --}}
<x-formular-rahmen titel="E-Mails abbestellen">
    <section class="max-w-xl rounded bg-white p-4 shadow-sm">
        <h1 class="mb-3 text-lg font-semibold">E-Mails abbestellen: {{ $bezeichnung }}</h1>
        @if ($erledigt !== null)
            <p class="text-sm">{{ $erledigt }}</p>
        @else
            <p class="mb-3 text-sm">Sie bekommen dann keine E-Mails dieser Art mehr. Nachrichten, die wir Ihnen als Mitglied senden müssen, etwa die Einladung zur Mitgliederversammlung oder Beitragsinformationen, kommen weiter.</p>
            <form method="post">@csrf<button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Abbestellen</button></form>
        @endif
    </section>
</x-formular-rahmen>

<x-formular-rahmen titel="Abmelden">
    <section class="max-w-xl rounded bg-white p-4 shadow-sm">
        <h1 class="mb-3 text-lg font-semibold">{{ $veranstaltung->bezeichnung }} am {{ date('d.m.Y', strtotime($veranstaltung->beginn)) }}</h1>
        @if ($erledigt !== null)
            <p class="text-sm">{{ $erledigt }}</p>
        @else
            <p class="mb-3 text-sm">Möchten Sie sich wirklich abmelden?</p>
            <form method="post">@csrf<button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Abmelden</button></form>
        @endif
    </section>
</x-formular-rahmen>

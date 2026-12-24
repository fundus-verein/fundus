<x-portal-rahmen titel="Meine Spenden">
    <h1 class="mb-4 text-xl font-semibold">Spenden und Bestätigungen</h1>
    <p class="mb-4 text-sm"><a href="{{ route('portal.start') }}" class="underline">← Zur Übersicht</a></p>
    <section class="mb-4 rounded bg-white p-4 shadow-sm">
        <h2 class="mb-2 text-lg font-semibold">Zuwendungsbestätigungen</h2>
        <ul class="space-y-1 text-sm">
            @forelse ($bestaetigungen as $b)
                <li>{{ $b->nummer }} vom {{ \App\Support\Anzeige::datum($b->ausgestellt_am) }}, {{ \App\Support\Anzeige::euro($b->betrag) }}:
                    @if ($b->form === 'elektronisch') <a href="{{ route('portal.spenden.bestaetigung', $b->id) }}" class="underline">PDF herunterladen</a> @else per Post @endif</li>
            @empty
                <li class="text-zinc-600">Noch keine.</li>
            @endforelse
        </ul>
    </section>
    <section class="rounded bg-white p-4 shadow-sm">
        <h2 class="mb-2 text-lg font-semibold">Spenden</h2>
        <ul class="space-y-1 text-sm">
            @forelse ($spenden as $s)
                <li>{{ \App\Support\Anzeige::datum($s->datum) }}: {{ \App\Support\Anzeige::euro($s->betrag) }}{{ $s->sache ? ' ('.$s->sache.')' : ($s->art === 'aufwand' ? ' (Verzicht auf Auslagen)' : '') }}</li>
            @empty
                <li class="text-zinc-600">Noch keine.</li>
            @endforelse
        </ul>
    </section>
</x-portal-rahmen>

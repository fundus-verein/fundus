<x-portal-rahmen titel="Dateien des Vereins">
    <h1 class="mb-4 text-xl font-semibold">Dateien des Vereins</h1>
    <p class="mb-4 text-sm"><a href="{{ route('portal.start') }}" class="underline">← Zur Übersicht</a></p>
    <section class="rounded bg-white p-4 shadow-sm">
        @forelse ($dateien as $d)
            <div class="border-t border-zinc-200 py-3 first:border-t-0 first:pt-0">
                <a href="{{ route('portal.datei', $d->id) }}" class="font-medium underline" target="_blank" rel="noopener">{{ $d->titel }} (PDF, {{ \Illuminate\Support\Number::fileSize((int) $d->groesse) }})</a>
                <p class="text-sm text-zinc-600">Seit {{ \App\Support\Anzeige::datum($d->ab) }}@if ($d->beschreibung). {{ $d->beschreibung }}@endif</p>
            </div>
        @empty
            <p class="text-sm text-zinc-600">Zurzeit hat der Verein keine Dateien bereitgestellt.</p>
        @endforelse
    </section>
</x-portal-rahmen>

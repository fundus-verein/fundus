<x-formular-rahmen titel="E-Mail-Adresse bestätigen">
    <section class="max-w-xl rounded bg-white p-4 shadow-sm">
        <h1 class="mb-3 text-lg font-semibold">E-Mail-Adresse bestätigen</h1>
        <p class="mb-3 text-sm text-zinc-700">Mit dem Knopf unten bestätigen Sie, dass die Adresse Ihnen gehört und Ihre Eingabe beim Verein eingehen soll.</p>
        <form method="post" action="{{ route('formulare.bestaetigen', ['token' => $token]) }}">
            @csrf
            <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Bestätigen und absenden</button>
        </form>
    </section>
</x-formular-rahmen>

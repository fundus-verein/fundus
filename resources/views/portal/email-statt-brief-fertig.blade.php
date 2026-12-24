{{-- Ergebnis nach dem Knopf „Ja, Post per E-Mail“ (Fachkonzept 15.2, 11.4) --}}
<x-portal-rahmen titel="Post per E-Mail">
    <section class="max-w-md rounded bg-white p-4 shadow-sm">
        @if ($fehler !== null)
            <h1 class="mb-3 text-lg font-semibold">Das hat nicht geklappt</h1>
            <p class="text-sm text-zinc-700">{{ $fehler }}</p>
        @else
            <h1 class="mb-3 text-lg font-semibold">Gespeichert: Post kommt per E-Mail</h1>
            <p class="mb-3 text-sm text-zinc-700">Ab heute schickt Ihnen der Verein Post an <strong>{{ $email }}</strong>. Eine Bestätigung ist unterwegs.</p>
            <p class="text-sm text-zinc-700">Mit dieser Adresse können Sie sich jetzt auch im Mitgliederportal anmelden und dort Ihre Angaben selbst pflegen.</p>
            {{-- Ohne Kennwort-Zugang (portal.zugang „nur Anmeldelink“) gibt es keine Registrierung, nur die Anmeldung per Link --}}
            @if (app(\App\Portal\Portalfunktionen::class)->an('kennwort'))
                <p class="mt-4 text-sm"><a href="{{ route('portal.registrieren') }}" class="underline">Zugang zum Mitgliederportal anlegen</a></p>
            @else
                <p class="mt-4 text-sm"><a href="{{ route('portal.anmelden') }}" class="underline">Zum Mitgliederportal</a></p>
            @endif
        @endif
    </section>
</x-portal-rahmen>

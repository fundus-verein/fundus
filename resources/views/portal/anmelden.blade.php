<x-portal-rahmen titel="Anmelden">
    {{-- Welche Wege es gibt, stellt der Verein ein (portal.zugang, 15.2): Kennwort, Anmeldelink oder beides --}}
    @php($pf = app(\App\Portal\Portalfunktionen::class))
    @php($kennwort = $pf->an('kennwort'))
    @php($link = $pf->an('anmeldelink'))
    <div class="grid gap-6 {{ $kennwort && $link ? 'sm:grid-cols-2' : 'max-w-md' }}">
        @if ($kennwort)
            <section class="rounded bg-white p-4 shadow-sm">
                <h1 class="mb-3 text-lg font-semibold">Mit Kennwort anmelden</h1>
                <form method="post" action="{{ route('portal.anmelden') }}" class="space-y-3">
                    @csrf
                    <label class="block text-sm">E-Mail-Adresse
                        <input type="email" name="email" value="{{ old('email') }}" required autocomplete="username" class="mt-1 w-full rounded border border-zinc-300 px-2 py-1.5">
                    </label>
                    <label class="block text-sm">Kennwort
                        <input type="password" name="password" required autocomplete="current-password" class="mt-1 w-full rounded border border-zinc-300 px-2 py-1.5">
                    </label>
                    <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Anmelden</button>
                </form>
            </section>
        @endif
        @if ($link)
            <section class="rounded bg-white p-4 shadow-sm">
                @if ($kennwort)
                    <h2 class="mb-3 text-lg font-semibold">Anmeldelink per E-Mail</h2>
                @else
                    <h1 class="mb-3 text-lg font-semibold">Anmeldelink per E-Mail</h1>
                @endif
                <p class="mb-3 text-sm text-zinc-600">{{ $kennwort ? 'Ohne Kennwort und ohne Registrierung, mit' : 'Mit' }} der E-Mail-Adresse, die beim Verein hinterlegt ist: Wir schicken Ihnen einen Link, der {{ \App\Portal\Portalzugang::ANMELDELINK_MINUTEN }} Minuten gilt und einmal funktioniert.{{ $kennwort ? ' Auch gut, wenn Sie Ihr Kennwort vergessen haben.' : '' }}</p>
                <form method="post" action="{{ route('portal.anmeldelink.anfordern') }}" class="space-y-3">
                    @csrf
                    <label class="block text-sm">E-Mail-Adresse
                        <input type="email" name="email" required autocomplete="email" class="mt-1 w-full rounded border border-zinc-300 px-2 py-1.5">
                    </label>
                    <button type="submit" class="rounded border border-zinc-900 px-3 py-1.5 text-sm">Link schicken</button>
                </form>
            </section>
        @endif
    </div>
    @if ($kennwort && $link)
        <p class="mt-6 text-sm">Lieber mit Kennwort? <a href="{{ route('portal.registrieren') }}" class="underline">Jetzt registrieren</a> – mit der E-Mail-Adresse, die beim Verein hinterlegt ist.</p>
    @elseif ($kennwort)
        <p class="mt-6 text-sm">Noch kein Kennwort oder vergessen? <a href="{{ route('portal.registrieren') }}" class="underline">Link zum Kennwort anfordern</a> – mit der E-Mail-Adresse, die beim Verein hinterlegt ist.</p>
    @endif
</x-portal-rahmen>

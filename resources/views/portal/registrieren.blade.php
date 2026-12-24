<x-portal-rahmen titel="Registrieren">
    <section class="max-w-md rounded bg-white p-4 shadow-sm">
        <h1 class="mb-3 text-lg font-semibold">Zugang zum Mitgliederportal</h1>
        <p class="mb-3 text-sm text-zinc-600">Geben Sie die E-Mail-Adresse ein, die beim Verein für Sie hinterlegt ist. Sie bekommen einen Link, mit dem Sie Ihr Kennwort festlegen. Eine Mitgliedsnummer brauchen Sie nicht.</p>
        <form method="post" action="{{ route('portal.registrieren') }}" class="space-y-3">
            @csrf
            <label class="block text-sm">E-Mail-Adresse
                <input type="email" name="email" value="{{ old('email') }}" required autocomplete="email" class="mt-1 w-full rounded border border-zinc-300 px-2 py-1.5">
            </label>
            <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Link anfordern</button>
        </form>
    </section>
    <p class="mt-6 text-sm"><a href="{{ route('portal.anmelden') }}" class="underline">Zur Anmeldung</a></p>
</x-portal-rahmen>

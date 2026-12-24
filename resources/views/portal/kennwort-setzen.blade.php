<x-portal-rahmen titel="Kennwort festlegen">
    <section class="max-w-md rounded bg-white p-4 shadow-sm">
        <h1 class="mb-3 text-lg font-semibold">Kennwort festlegen</h1>
        <p class="mb-3 text-sm text-zinc-600">Für {{ $email }}. Mindestens {{ $mindestlaenge }} Zeichen.</p>
        <form method="post" action="{{ request()->fullUrl() }}" class="space-y-3">
            @csrf
            <label class="block text-sm">Kennwort
                <input type="password" name="password" required minlength="{{ $mindestlaenge }}" autocomplete="new-password" class="mt-1 w-full rounded border border-zinc-300 px-2 py-1.5">
            </label>
            <label class="block text-sm">Kennwort wiederholen
                <input type="password" name="password_confirmation" required minlength="{{ $mindestlaenge }}" autocomplete="new-password" class="mt-1 w-full rounded border border-zinc-300 px-2 py-1.5">
            </label>
            <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">{{ $knopf }}</button>
        </form>
    </section>
</x-portal-rahmen>

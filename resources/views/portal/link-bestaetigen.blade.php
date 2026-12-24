{{-- Ein Link aus einer E-Mail wird erst mit dem Knopf eingelöst, nicht schon beim Öffnen: Mail-Scanner und
     Vorschauen rufen Links ab und würden ihn sonst entwerten (Sicherheitsprüfung 19.11.2026, M2). --}}
<x-portal-rahmen :titel="$titel">
    <section class="max-w-md rounded bg-white p-4 shadow-sm">
        <h1 class="mb-3 text-lg font-semibold">{{ $titel }}</h1>
        <p class="mb-3 text-sm text-zinc-600">{{ $text }}</p>
        <form method="post" action="{{ request()->fullUrl() }}">
            @csrf
            <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">{{ $knopf }}</button>
        </form>
    </section>
</x-portal-rahmen>

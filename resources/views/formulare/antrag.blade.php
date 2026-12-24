<x-formular-rahmen titel="Ihr Förderantrag">
    <section class="mb-4 rounded bg-white p-4 shadow-sm">
        <h1 class="mb-2 text-lg font-semibold">Förderantrag {{ $a['nummer'] }}</h1>
        @if (session('status'))<p role="status" class="mb-3 rounded border border-green-300 bg-green-50 px-3 py-2 text-sm">{{ session('status') }}</p>@endif
        <dl class="grid grid-cols-[8rem_1fr] gap-y-1 text-sm">
            <dt class="text-zinc-600">Titel</dt><dd>{{ $a['titel'] }}</dd>
            <dt class="text-zinc-600">Eingegangen</dt><dd>{{ date('d.m.Y', strtotime($a['eingang_am'])) }}</dd>
            <dt class="text-zinc-600">Stand</dt><dd class="font-medium">{{ $a['status'] }}</dd>
            @if ($a['richtlinie'])
                <dt class="text-zinc-600">Grundlage</dt><dd><a href="{{ route('formulare.antrag.richtlinie', $token) }}" class="underline">{{ $a['richtlinie']->bezeichnung }}, Fassung {{ $a['richtlinie']->nummer }}</a></dd>
            @endif
        </dl>
    </section>
    <section class="rounded bg-white p-4 shadow-sm">
        <h2 class="mb-2 font-semibold">Unterlagen</h2>
        @if ($a['unterlagen'] !== [])
            <ul class="mb-3 list-disc pl-5 text-sm">@foreach ($a['unterlagen'] as $u)<li>{{ $u }}</li>@endforeach</ul>
        @endif
        <form method="post" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <label class="block text-sm">Unterlagen nachreichen (PDF oder Foto, je höchstens {{ $mb }} MB)
                <input type="file" name="anlagen[]" multiple required accept=".pdf,.jpg,.jpeg,.png" class="mt-1 block w-full text-sm">
            </label>
            <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Hochladen</button>
        </form>
    </section>
</x-formular-rahmen>

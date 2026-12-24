{{--
    Antwort auf eine Rückfrage zum Förderantrag (App\Http\Controllers\Formulare\Rueckfrageantwort, Fachkonzept 13.5, 15.3).
    Zugang nur über den Link aus der E-Mail; gezeigt wird genau diese Rückfrage.
--}}
@php
    $datum = fn (string $d): string => \Illuminate\Support\Carbon::parse($d)->format('d.m.Y');
@endphp
<x-formular-rahmen titel="Rückfrage zum Förderantrag">
    <section class="rounded bg-white p-4 shadow-sm">
        <h1 class="mb-1 text-lg font-semibold">Rückfrage zu Ihrem Förderantrag</h1>
        <p class="mb-3 text-sm text-zinc-700">{{ $r['nummer'] }}: {{ $r['titel'] }}</p>
        @if (session('beantwortet'))
            <p role="status" class="mb-3 rounded border border-green-300 bg-green-50 px-3 py-2 text-sm">Vielen Dank, Ihre Antwort ist beim Verein eingegangen.</p>
        @endif

        <div class="mb-4 rounded border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm">
            <p class="text-xs text-zinc-500">Frage vom {{ $datum($r['gestellt_am']) }}@if ($r['frist']), Antwort erbeten bis {{ $datum($r['frist']) }}@endif</p>
            <p class="whitespace-pre-line font-medium">{{ $r['frage'] }}</p>
        </div>

        @if ($r['antwort'] !== null)
            <h2 class="mb-1 font-semibold">Ihre Antwort vom {{ $datum($r['antwort']->eingegangen_am) }}</h2>
            <p class="whitespace-pre-line rounded border border-zinc-200 px-3 py-2 text-sm">{{ $r['antwort']->antwort }}</p>
            @if ($r['anlagen'] !== [])
                <p class="mt-2 text-sm text-zinc-700">Anlagen: {{ implode(', ', array_map(fn (string $t): string => preg_replace('/^Anlage zur Antwort auf eine Rückfrage: /', '', $t), $r['anlagen'])) }}</p>
            @endif
        @elseif (! $r['gueltig'])
            <p class="rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm">Dieser Link gilt nicht mehr. Bitte melden Sie sich beim Verein, wenn Sie noch antworten möchten.</p>
        @else
            <form method="post" action="{{ route('formulare.rueckfrage', ['token' => $token]) }}" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <label class="block text-sm">Ihre Antwort
                    <textarea name="antwort" required rows="6" maxlength="5000" class="mt-1 w-full rounded border border-zinc-300 px-2 py-1.5">{{ old('antwort') }}</textarea>
                </label>
                <label class="block text-sm">Anlagen (optional): PDF, JPEG oder PNG, höchstens {{ $hoechstens['anzahl'] }} Dateien mit je {{ $hoechstens['mb'] }} MB
                    <input type="file" name="anlagen[]" multiple accept="application/pdf,image/jpeg,image/png" class="mt-1 block w-full text-sm">
                </label>
                <p class="text-xs text-zinc-600">Bitte keine Angaben zu Gesundheit oder anderen besonders schützenswerten Daten, auch nicht zu einzelnen Kindern. Die Antwort lässt sich danach nicht mehr ändern.</p>
                <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Antwort senden</button>
            </form>
        @endif
    </section>
</x-formular-rahmen>

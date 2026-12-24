@php($feld = 'mt-1 w-full rounded border border-zinc-300 px-2 py-1.5')
<x-portal-rahmen titel="Meine Auslagen">
    <h1 class="mb-4 text-xl font-semibold">Meine Auslagen</h1>
    <p class="mb-4 text-sm"><a href="{{ route('portal.start') }}" class="underline">← Zur Übersicht</a></p>

    <section class="mb-4 rounded bg-white p-4 shadow-sm">
        <h2 class="mb-1 text-lg font-semibold">Auslagen einreichen</h2>
        <p class="mb-3 text-sm text-zinc-600">Je Auslage ein Beleg (Foto oder PDF, höchstens 10 MB, zusammen höchstens {{ $mbGesamt }} MB). Bei einer Fahrt genügen die Kilometer. Leere Zeilen werden nicht gesendet.</p>
        <form method="post" action="{{ route('portal.auslagen') }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <div class="flex flex-wrap gap-4 text-sm">
                <label><input type="radio" name="art" value="erstattung" @checked(old('art', 'erstattung') === 'erstattung')> Bitte erstatten</label>
                <label><input type="radio" name="art" value="verzicht" @checked(old('art') === 'verzicht')> Ich verzichte (Aufwandsspende)</label>
            </div>
            {{-- Erstattung an ein schon erfasstes Konto oder an eine neue IBAN; die neue wird eine Bankverbindung (10.13) --}}
            @if ($konten !== [])
                <fieldset class="text-sm">
                    <legend class="mb-1">Erstatten auf (bei Erstattung)</legend>
                    @foreach ($konten as $id => $text)
                        <label class="block"><input type="radio" name="bankverbindung" value="{{ $id }}" @checked((string) old('bankverbindung', array_key_first($konten)) === (string) $id)> {{ $text }}</label>
                    @endforeach
                    <label class="block"><input type="radio" name="bankverbindung" value="" @checked(old('bankverbindung', array_key_first($konten)) === '')> ein anderes Konto:</label>
                </fieldset>
            @endif
            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block text-sm">{{ $konten === [] ? 'IBAN (bei Erstattung)' : 'IBAN des anderen Kontos' }}
                    <input type="text" name="iban" value="{{ old('iban') }}" maxlength="42" autocomplete="off" class="{{ $feld }}">
                </label>
                <label class="block text-sm">Kontoinhaber, falls abweichend
                    <input type="text" name="kontoinhaber" value="{{ old('kontoinhaber') }}" maxlength="70" autocomplete="off" class="{{ $feld }}">
                </label>
            </div>
            @for ($i = 0; $i < $zeilen; $i++)
                <fieldset class="grid gap-2 rounded border border-zinc-200 p-3 sm:grid-cols-2">
                    <legend class="px-1 text-sm font-medium">Auslage {{ $i + 1 }}</legend>
                    <label class="block text-sm">Datum
                        <input type="date" name="position[{{ $i }}][datum]" value="{{ old("position.$i.datum") }}" max="{{ now()->toDateString() }}" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">Zweck
                        <input type="text" name="position[{{ $i }}][zweck]" value="{{ old("position.$i.zweck") }}" maxlength="300" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">Betrag in Euro
                        <input type="text" inputmode="decimal" name="position[{{ $i }}][betrag]" value="{{ old("position.$i.betrag") }}" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">oder Fahrt in Kilometern
                        <input type="number" min="1" name="position[{{ $i }}][kilometer]" value="{{ old("position.$i.kilometer") }}" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm sm:col-span-2">Beleg
                        <input type="file" name="position[{{ $i }}][beleg]" accept="image/jpeg,image/png,application/pdf" class="mt-1 block w-full text-sm">
                    </label>
                </fieldset>
            @endfor
            <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Auslagen einreichen</button>
        </form>
    </section>

    <section class="rounded bg-white p-4 shadow-sm">
        <h2 class="mb-1 text-lg font-semibold">Bisherige Anträge</h2>
        @forelse ($antraege as $a)
            <p class="border-t border-zinc-200 py-2 text-sm">
                Antrag {{ $a->id }} vom {{ \App\Support\Anzeige::datum($a->eingereicht_am) }}: {{ \App\Support\Anzeige::euro($a->summe) }},
                {{ \App\Auslagen\Auslagenantraege::ARTEN[$a->art] }}, <strong>{{ $a->stand }}</strong>@if ($a->ablehnungsgrund) ({{ $a->ablehnungsgrund }})@endif
            </p>
        @empty
            <p class="text-sm text-zinc-600">Noch keine.</p>
        @endforelse
    </section>
</x-portal-rahmen>

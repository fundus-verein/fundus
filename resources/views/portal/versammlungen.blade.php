<x-portal-rahmen titel="Mitgliederversammlung">
    <h1 class="mb-4 text-xl font-semibold">Mitgliederversammlung</h1>
    <p class="mb-4 text-sm"><a href="{{ route('portal.start') }}" class="underline">← Zur Übersicht</a></p>

    @forelse ($versammlungen as $v)
        <section class="mb-4 rounded bg-white p-4 shadow-sm" aria-labelledby="mv-{{ $v['id'] }}">
            <h2 id="mv-{{ $v['id'] }}" class="mb-2 text-lg font-semibold">{{ ucfirst($v['art']) }} am {{ date('d.m.Y', strtotime($v['datum'])) }}</h2>
            <dl class="mb-3 grid grid-cols-[8rem_1fr] gap-x-3 gap-y-1 text-sm">
                <dt class="text-zinc-600">Beginn</dt><dd>{{ $v['beginn'] }} Uhr</dd>
                <dt class="text-zinc-600">Ort</dt><dd>{{ $v['ort'] }}</dd>
                <dt class="text-zinc-600">Form</dt><dd>{{ $v['form_text'] }}</dd>
                @if ($v['zugangsweg'] !== null)
                    <dt class="text-zinc-600">Online-Zugang</dt><dd>{{ $v['zugangsweg'] }}</dd>
                @endif
            </dl>
            @if ($v['tagesordnung'] !== [])
                <h3 class="mb-1 text-sm font-semibold">Tagesordnung</h3>
                <ol class="mb-3 space-y-1 text-sm">
                    @foreach ($v['tagesordnung'] as $t)
                        <li>TOP {{ $t['nummer'] }}: {{ $t['titel'] }}@if ($t['beschreibung'] !== null) <span class="text-zinc-600">– {{ $t['beschreibung'] }}</span>@endif</li>
                    @endforeach
                </ol>
            @endif
            <p class="mb-3 text-xs text-zinc-500">
                {{ $v['stimmberechtigt'] ? 'Nach heutigem Stand sind Sie stimmberechtigt.' : 'Nach heutigem Stand haben Sie keine eigene Stimme; Sie können trotzdem teilnehmen.' }}
                Die Anmeldung erteilt kein Stimmrecht, das stellt der Verein zum Stichtag fest.
            </p>

            @if ($v['angemeldet'] !== null)
                <p class="mb-2 text-sm">Sie sind angemeldet ({{ $v['teilnahmearten'][$v['angemeldet']] ?? $v['angemeldet'] }}).</p>
                <form method="post" action="{{ route('portal.versammlung.abmelden', $v['id']) }}">
                    @csrf
                    <button type="submit" class="rounded border border-zinc-400 px-3 py-1.5 text-sm">Abmelden</button>
                </form>
            @else
                <form method="post" action="{{ route('portal.versammlung.anmelden', $v['id']) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    @if (count($v['teilnahmearten']) > 1)
                        <label class="text-sm">Ich nehme teil
                            <select name="teilnahme" class="mt-0.5 block rounded border border-zinc-300 px-2 py-1.5 text-sm">
                                @foreach ($v['teilnahmearten'] as $wert => $text)
                                    <option value="{{ $wert }}">{{ $text }}</option>
                                @endforeach
                            </select>
                        </label>
                    @else
                        <input type="hidden" name="teilnahme" value="{{ array_key_first($v['teilnahmearten']) }}">
                    @endif
                    <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Anmelden</button>
                </form>
            @endif
        </section>
    @empty
        <p class="rounded bg-white p-4 text-sm text-zinc-600 shadow-sm">Zurzeit gibt es keine Versammlung, zu der Sie sich anmelden können.</p>
    @endforelse

    {{-- Anträge im Portal schaltet der Verein ein (portal.versammlung_antraege, 15.2); „Meine Anträge“ bleibt sichtbar --}}
    @foreach (app(\App\Portal\Portalfunktionen::class)->an('versammlung_antraege') ? $antragsfaehig : [] as $v)
        <section class="mb-4 rounded bg-white p-4 shadow-sm" aria-labelledby="antrag-{{ $v['id'] }}">
            <h2 id="antrag-{{ $v['id'] }}" class="mb-2 text-lg font-semibold">Antrag zur Versammlung am {{ date('d.m.Y', strtotime($v['datum'])) }}</h2>
            <p class="mb-3 text-sm text-zinc-600">
                @if ($v['verspaetet'])
                    Die Frist für Anträge ist am {{ date('d.m.Y', strtotime($v['frist'])) }} abgelaufen. Der Vorstand entscheidet, ob er einen späteren Antrag noch zulässt.
                @else
                    Anträge sind bis zum {{ date('d.m.Y', strtotime($v['frist'])) }} möglich.
                @endif
            </p>
            <form method="post" action="{{ route('portal.versammlung.antrag', $v['id']) }}" class="space-y-3">
                @csrf
                <label class="block text-sm">Betreff
                    <input name="titel" required maxlength="200" value="{{ old('titel') }}" class="mt-0.5 block w-full rounded border border-zinc-300 px-2 py-1.5 text-sm">
                </label>
                <label class="block text-sm">Wortlaut
                    <textarea name="wortlaut" required maxlength="5000" rows="4" class="mt-0.5 block w-full rounded border border-zinc-300 px-2 py-1.5 text-sm">{{ old('wortlaut') }}</textarea>
                </label>
                <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Antrag stellen</button>
            </form>
        </section>
    @endforeach

    @if ($antraege !== [])
        <section class="mb-4 rounded bg-white p-4 shadow-sm" aria-labelledby="meine-antraege">
            <h2 id="meine-antraege" class="mb-2 text-lg font-semibold">Meine Anträge</h2>
            <ul class="space-y-1 text-sm">
                @foreach ($antraege as $a)
                    <li>{{ $a->titel }} (Versammlung am {{ date('d.m.Y', strtotime($a->datum)) }}): {{ ['offen' => 'eingegangen', 'zugelassen' => 'zugelassen', 'abgelehnt' => 'nicht zugelassen'][$a->status] }}@if ($a->begruendung) <span class="text-zinc-600">– {{ $a->begruendung }}</span>@endif</li>
                @endforeach
            </ul>
        </section>
    @endif
</x-portal-rahmen>

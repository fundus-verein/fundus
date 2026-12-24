@php($feld = 'mt-1 w-full rounded border border-zinc-300 px-2 py-1.5')
@php($knopf = 'rounded bg-zinc-900 px-3 py-1.5 text-sm text-white')
@php($hell = 'rounded border border-zinc-900 px-3 py-1.5 text-sm')
{{-- Einzelne Funktionen schaltet der Verein ab (App\Portal\Portalfunktionen, 15.2) --}}
@php($pf = app(\App\Portal\Portalfunktionen::class))
<x-portal-rahmen titel="Meine Mitgliedschaft">
    <h1 class="mb-4 text-xl font-semibold">Meine Mitgliedschaft</h1>
    <p class="mb-4 text-sm"><a href="{{ route('portal.start') }}" class="underline">← Zur Übersicht</a></p>

    @if ($mitgliedschaft)
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Mitgliedsnummer {{ $mitgliedschaft['nummer'] }}</h2>
            <p class="mb-3 text-sm">{{ ucfirst($mitgliedschaft['status']->bezeichnung()) }}@if ($mitgliedschaft['eintritt']), Mitglied seit {{ \App\Support\Anzeige::datum($mitgliedschaft['eintritt']) }}@endif
                @if ($mitgliedschaft['gekuendigt_bis'])<strong>Gekündigt, Mitglied bis einschließlich {{ \App\Support\Anzeige::datum($mitgliedschaft['gekuendigt_bis']) }}.</strong>@endif</p>
            @if ($pf->an('bescheinigung'))
                <a href="{{ route('portal.mitgliedschaft.bescheinigung') }}" class="{{ $hell }}">Mitgliedsbescheinigung (PDF)</a>
            @endif
        </section>
    @endif

    @foreach ($pf->an('beitrag_aendern') ? $beitraege : [] as $b)
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">{{ $b['beitragsart'] }}: Höhe ändern</h2>
            @php($stand = implode(', ', array_filter([$b['heute'] === null ? null : 'Zurzeit '.\App\Support\Anzeige::euro($b['heute']).' im Jahr',
                $b['heute'] === $b['jahresbetrag'] ? null : 'ab '.\App\Support\Anzeige::datum($beitragAb).' '.\App\Support\Anzeige::euro($b['jahresbetrag'])])).'.')
            <p class="mb-3 text-sm text-zinc-600">{{ ucfirst($stand) }} Eine Änderung gilt ab {{ \App\Support\Anzeige::datum($beitragAb) }}; den Mindestbeitrag prüfen wir.</p>
            <form method="post" action="{{ route('portal.mitgliedschaft.beitrag') }}" class="flex flex-wrap items-end gap-3">
                @csrf
                <input type="hidden" name="vereinbarung" value="{{ $b['id'] }}">
                <label class="block text-sm">Neuer Jahresbeitrag in Euro<input type="text" inputmode="decimal" name="betrag" required class="{{ $feld }}"></label>
                <button type="submit" class="{{ $knopf }}">Beitrag ändern</button>
            </form>
        </section>
    @endforeach

    @if ($pf->an('einwilligungen'))
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Einwilligungen</h2>
            <p class="mb-2 text-sm text-zinc-600">Freiwillig und jederzeit widerrufbar.</p>
            @foreach ($einwilligungen as $e)
                <form method="post" action="{{ route('portal.mitgliedschaft.einwilligung') }}" class="flex flex-wrap items-center justify-between gap-2 border-t border-zinc-200 py-2 text-sm">
                    @csrf
                    <input type="hidden" name="zweck" value="{{ $e->schluessel }}">
                    <span>{{ $e->bezeichnung }}: <strong>{{ $e->wirksam ? 'erteilt' : ($e->erteilt ? 'noch nicht bestätigt' : 'nicht erteilt') }}</strong></span>
                    @if ($e->erteilt)
                        <button type="submit" name="aktion" value="widerrufen" class="{{ $hell }}">Widerrufen</button>
                    @else
                        <button type="submit" name="aktion" value="erteilen" class="{{ $hell }}" title="{{ \App\Portal\EigeneMitgliedschaft::wortlaut($e->bezeichnung) }}">Einwilligen</button>
                    @endif
                </form>
            @endforeach
            <p class="mt-2 text-xs text-zinc-500">Mit „Einwilligen“ erklären Sie: „Ich willige ein: (Bezeichnung). Die Einwilligung ist freiwillig, ich kann sie jederzeit mit Wirkung für die Zukunft widerrufen.“</p>
        </section>
    @endif

    @if ($pf->an('name_aendern'))
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Name</h2>
            <p class="mb-3 text-sm text-zinc-600">Zurzeit {{ $name }}. Eine Änderung prüft der Verein zuerst.</p>
            <form method="post" action="{{ route('portal.mitgliedschaft.name') }}" class="grid gap-3 sm:grid-cols-2">
                @csrf
                <label class="block text-sm">Vorname<input type="text" name="vorname" value="{{ old('vorname') }}" required maxlength="100" class="{{ $feld }}"></label>
                <label class="block text-sm">Nachname<input type="text" name="nachname" value="{{ old('nachname') }}" required maxlength="100" class="{{ $feld }}"></label>
                <label class="block text-sm">Gilt ab<input type="date" name="ab" value="{{ old('ab', $heute) }}" required class="{{ $feld }}"></label>
                <label class="block text-sm">Grund (optional)<input type="text" name="begruendung" value="{{ old('begruendung') }}" maxlength="500" class="{{ $feld }}"></label>
                <div><button type="submit" class="{{ $knopf }}">Namensänderung beantragen</button></div>
            </form>
        </section>
    @endif

    @if ($pf->an('datenexport'))
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Meine Daten</h2>
            <p class="mb-3 text-sm text-zinc-600">Alles, was der Verein über Sie gespeichert hat, als PDF, CSV und JSON (Art. 15 und 20 DSGVO).</p>
            <form method="post" action="{{ route('portal.mitgliedschaft.export') }}">@csrf<button type="submit" class="{{ $hell }}">Meine Daten herunterladen</button></form>
        </section>
    @endif

    @if ($regelwerke !== [] || $beimBeitritt !== [])
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Satzung und Ordnungen</h2>
            <ul class="space-y-1 text-sm">
                @foreach ($regelwerke as $r)
                    <li><a href="{{ route('portal.regelwerk', $r->fassung_id) }}" class="underline">{{ $r->bezeichnung }}</a>, Fassung {{ $r->nummer }}, gilt seit {{ \App\Support\Anzeige::datum($r->gilt_seit) }}</li>
                @endforeach
                @foreach ($beimBeitritt as $r)
                    <li class="text-zinc-600">Bei Ihrem Beitritt galt: <a href="{{ route('portal.regelwerk', $r->id) }}" class="underline">{{ $r->bezeichnung }}, Fassung {{ $r->nummer }}</a></li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($mitgliedschaft && ! $mitgliedschaft['gekuendigt_bis'] && $pf->an('kuendigung'))
        <section class="rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Kündigen</h2>
            <p class="mb-3 text-sm text-zinc-600">Kündigen Sie heute, sind Sie laut Satzung Mitglied bis einschließlich {{ \App\Support\Anzeige::datum($austritt) }}. Beitrag und Lastschriftmandat enden dann auch.</p>
            <form method="post" action="{{ route('portal.mitgliedschaft.kuendigen') }}" class="space-y-3">
                @csrf
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="bestaetigt" value="1" class="mt-1"><span>Ja, ich möchte meine Mitgliedschaft kündigen.</span></label>
                <button type="submit" class="{{ $hell }}">Mitgliedschaft kündigen</button>
            </form>
        </section>
    @endif
</x-portal-rahmen>

<x-portal-rahmen titel="Veranstaltungen">
    <h1 class="mb-4 text-xl font-semibold">Veranstaltungen und Helferdienste</h1>
    <p class="mb-4 text-sm"><a href="{{ route('portal.start') }}" class="underline">← Zur Übersicht</a></p>
    {{-- Anmeldung und Helferdienste schaltet der Verein einzeln ab (App\Portal\Portalfunktionen, 15.2) --}}
    @php($pf = app(\App\Portal\Portalfunktionen::class))

    @forelse ($liste as $e)
        @php($v = $e['v'])
        <section class="mb-4 rounded bg-white p-4 shadow-sm" aria-labelledby="v-{{ $v->id }}">
            <h2 id="v-{{ $v->id }}" class="mb-1 text-lg font-semibold">{{ $v->bezeichnung }}</h2>
            <p class="mb-3 text-sm text-zinc-600">{{ date('d.m.Y, H:i', strtotime($v->beginn)) }} bis {{ date(substr($v->beginn, 0, 10) === substr($v->ende, 0, 10) ? 'H:i' : 'd.m.Y, H:i', strtotime($v->ende)) }} Uhr{{ $v->ort ? ', '.$v->ort : '' }}</p>

            @if ($v->anmeldung_erforderlich && $pf->an('veranstaltungen'))
                @if ($e['status'] !== null)
                    <p class="mb-2 text-sm">Ihr Stand: {{ $e['status']->bezeichnung() }}.</p>
                    <form method="post" action="{{ route('portal.veranstaltung.abmelden', $v->id) }}" class="mb-3">
                        @csrf
                        <button type="submit" class="rounded border border-zinc-400 px-3 py-1.5 text-sm">Abmelden</button>
                    </form>
                @else
                    <form method="post" action="{{ route('portal.veranstaltung.anmelden', $v->id) }}" class="mb-3 flex flex-wrap items-end gap-2">
                        @csrf
                        <label class="text-sm">Personen
                            <input type="number" name="personen" value="1" min="1" max="99" required class="mt-0.5 block w-20 rounded border border-zinc-300 px-2 py-1.5 text-sm">
                        </label>
                        <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Anmelden</button>
                        @if ($e['frei'] !== null)<span class="text-sm text-zinc-600">{{ $e['frei'] }} Plätze frei</span>@endif
                    </form>
                @endif
            @endif

            @if ($e['dienste'] !== [] && $pf->an('helferdienste'))
                <h3 class="mb-1 text-sm font-semibold">Helferdienste</h3>
                <ul class="divide-y divide-zinc-200 text-sm">
                    @foreach ($e['dienste'] as $z)
                        @php($d = $z['d'])
                        <li class="flex flex-wrap items-center justify-between gap-2 py-1.5">
                            <span>{{ $d->bezeichnung }}, {{ date('d.m. H:i', strtotime($d->beginn)) }} bis {{ date('H:i', strtotime($d->ende)) }} Uhr
                                <span class="text-zinc-600">({{ $d->besetzt }} von {{ $d->benoetigt }} besetzt)</span></span>
                            @if ($z['eigen'])
                                <form method="post" action="{{ route('portal.dienst.absagen', $d->id) }}">@csrf
                                    <button type="submit" class="rounded border border-zinc-400 px-3 py-1 text-sm">Doch nicht</button></form>
                            @elseif ($d->besetzt < $d->benoetigt)
                                <form method="post" action="{{ route('portal.dienst.uebernehmen', $d->id) }}">@csrf
                                    <button type="submit" class="rounded bg-zinc-900 px-3 py-1 text-sm text-white">Übernehmen</button></form>
                            @else
                                <span class="text-zinc-600">voll besetzt</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    @empty
        <p class="rounded bg-white p-4 text-sm text-zinc-600 shadow-sm">Zurzeit gibt es keine Veranstaltung mit Anmeldung oder Helferdiensten.</p>
    @endforelse

    @if ($abo !== null)
        <section class="mb-4 rounded bg-white p-4 shadow-sm" id="kalender">
            <h2 class="mb-1 text-lg font-semibold">Kalender abonnieren</h2>
            <p class="mb-3 text-sm text-zinc-600">Mit einem geheimen Link holen Handy oder Outlook Ihre Termine beim Verein: Veranstaltungen, Versammlungen und Ihre Helferdienste. Geben Sie ihn nicht weiter; wer ihn hat, sieht diese Termine.</p>
            @if (session('kalenderlink'))
                <label class="mb-3 block text-sm">Ihr Link (nur jetzt sichtbar), im Kalender als Abo oder Internetkalender eintragen
                    <input type="text" readonly value="{{ session('kalenderlink') }}" class="mt-1 w-full rounded border border-zinc-300 px-2 py-1.5 font-mono text-xs">
                </label>
            @endif
            <div class="flex flex-wrap gap-2">
                <form method="post" action="{{ route('portal.kalender') }}">
                    @csrf
                    <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">{{ $abo ? 'Neuen Link erzeugen' : 'Link erzeugen' }}</button>
                </form>
                @if ($abo)
                    <form method="post" action="{{ route('portal.kalender.beenden') }}">
                        @csrf
                        <button type="submit" class="rounded border border-zinc-900 px-3 py-1.5 text-sm">Abo beenden</button>
                    </form>
                @endif
            </div>
            @if ($abo)
                <p class="mt-2 text-xs text-zinc-600">Ein neuer Link macht den bisherigen ungültig.</p>
            @endif
        </section>
    @endif
</x-portal-rahmen>

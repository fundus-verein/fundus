<x-portal-rahmen titel="Meine Beiträge">
    <h1 class="mb-4 text-xl font-semibold">Meine Beiträge</h1>
    <p class="mb-4 text-sm"><a href="{{ route('portal.start') }}" class="underline">← Zur Übersicht</a></p>

    <section class="mb-4 rounded bg-white p-4 shadow-sm" aria-labelledby="vereinbarung-titel">
        <h2 id="vereinbarung-titel" class="mb-2 text-lg font-semibold">Meine Beitragsvereinbarung</h2>
        @forelse ($uebersicht['vereinbarungen'] as $v)
            <dl class="mb-3 grid grid-cols-[10rem_1fr] gap-x-3 gap-y-1 text-sm last:mb-0">
                <dt class="text-zinc-600">Beitragsart</dt><dd>{{ $v['beitragsart'] }} (Mitgliedsnummer {{ $v['mitgliedsnummer'] }})</dd>
                @if ($v['befreiungsgrund'] !== null)
                    <dt class="text-zinc-600">Befreiung</dt><dd>{{ $v['befreiungsgrund'] }}</dd>
                @else
                    <dt class="text-zinc-600">Jahresbeitrag</dt><dd>{{ $v['jahresbetrag'] }}</dd>
                    <dt class="text-zinc-600">Rhythmus</dt><dd>{{ $v['rhythmus'] }}</dd>
                    <dt class="text-zinc-600">Zahlweise</dt><dd>{{ $v['zahlweise'] }}</dd>
                @endif
                <dt class="text-zinc-600">Gilt seit</dt><dd>{{ date('d.m.Y', strtotime($v['ab'])) }}</dd>
            </dl>
        @empty
            <p class="text-sm text-zinc-600">Für Sie ist derzeit keine Beitragsvereinbarung hinterlegt.</p>
        @endforelse
        <p class="mt-3 text-xs text-zinc-500">Stimmt etwas nicht? Bitte melden Sie sich beim Verein.@if (app(\App\Portal\Portalfunktionen::class)->an('bank_aendern')) Die Bankverbindung ändern Sie unter <a href="{{ route('portal.kontaktdaten') }}" class="underline">Meine Kontaktdaten</a>.@endif</p>
    </section>

    <section class="rounded bg-white p-4 shadow-sm" aria-labelledby="forderungen-titel">
        <h2 id="forderungen-titel" class="mb-2 text-lg font-semibold">Meine Beiträge und Zahlungen</h2>
        @if ($uebersicht['forderungen'] === [])
            <p class="text-sm text-zinc-600">Es wurden noch keine Beiträge für Sie berechnet.</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b border-zinc-300 text-zinc-600">
                        <tr><th class="py-1 pr-3 font-medium">Zeitraum</th><th class="hidden py-1 pr-3 font-medium sm:table-cell">Fällig am</th><th class="py-1 pr-3 text-right font-medium">Betrag</th><th class="py-1 pr-3 text-right font-medium">Offen</th><th class="py-1 font-medium">Stand</th></tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200">
                        @foreach ($uebersicht['forderungen'] as $f)
                            <tr class="align-top">
                                {{-- Auf dem Telefon steht die Fälligkeit unter dem Zeitraum, sonst rollt die Tabelle seitwärts (Audit 22.12.2026, N14) --}}
                                <td class="py-1.5 pr-3">{{ date('d.m.Y', strtotime($f['von'])) }} – {{ date('d.m.Y', strtotime($f['bis'])) }}
                                    <span class="block text-xs text-zinc-500 sm:hidden">fällig {{ date('d.m.Y', strtotime($f['faellig_am'])) }}</span></td>
                                <td class="hidden py-1.5 pr-3 sm:table-cell">{{ date('d.m.Y', strtotime($f['faellig_am'])) }}</td>
                                <td class="whitespace-nowrap py-1.5 pr-3 text-right">{{ $f['betrag'] }}</td>
                                <td class="whitespace-nowrap py-1.5 pr-3 text-right">{{ $f['offen'] }}</td>
                                <td class="py-1.5">
                                    {{ $f['status'] }}
                                    @if ($f['gutschrift'] !== '0,00 €')
                                        <span class="block text-xs text-zinc-500">Gutschrift {{ $f['gutschrift'] }}</span>
                                    @endif
                                    @if ($f['hinweis'] !== null)
                                        <span class="block text-xs text-zinc-500">{{ $f['hinweis'] }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @if ($uebersicht['einzug'] !== null)
                <p class="mt-3 text-sm">Wird per Lastschrift eingezogen: <strong>{{ $uebersicht['einzug'] }}</strong>. Sie müssen dafür nichts überweisen.</p>
            @endif
            @if ($uebersicht['saldo'] !== null)
                <p class="mt-3 text-sm">Noch zu zahlen: <strong>{{ $uebersicht['saldo'] }}</strong></p>
            @endif
            @if ($uebersicht['guthaben'] !== '0,00 €')
                <p class="mt-3 text-sm">Guthaben: <strong>{{ $uebersicht['guthaben'] }}</strong></p>
            @endif
        @endif
    </section>
</x-portal-rahmen>

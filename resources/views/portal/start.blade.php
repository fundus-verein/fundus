<x-portal-rahmen titel="Übersicht">
    {{-- Einzelne Funktionen schaltet der Verein ab (App\Portal\Portalfunktionen, 15.2) --}}
    @php($pf = app(\App\Portal\Portalfunktionen::class))
    <h1 class="mb-4 text-xl font-semibold">Willkommen, {{ $name }}</h1>

    @if ($pf->an('kontaktdaten'))
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Meine Kontaktdaten</h2>
            <p class="text-sm text-zinc-600">Anschrift, E-Mail-Adresse und Bankverbindung ändern. <a href="{{ route('portal.kontaktdaten') }}" class="underline">Zu meinen Kontaktdaten</a></p>
        </section>
    @endif

    @php($selbst = array_keys(array_filter(['Beitragshöhe' => $pf->an('beitrag_aendern'), 'Einwilligungen' => $pf->an('einwilligungen'), 'Bescheinigung' => $pf->an('bescheinigung'),
        'eigene Daten' => $pf->an('datenexport'), 'Name' => $pf->an('name_aendern'), 'Kündigung' => $pf->an('kuendigung')])))
    <section class="mb-4 rounded bg-white p-4 shadow-sm">
        <h2 class="mb-1 text-lg font-semibold">Meine Mitgliedschaft</h2>
        <p class="text-sm text-zinc-600">Mitgliedsnummer, Satzung und Ordnungen{{ $selbst === [] ? '' : ', '.implode(', ', $selbst) }}. <a href="{{ route('portal.mitgliedschaft') }}" class="underline">Zu meiner Mitgliedschaft</a></p>
    </section>

    @if ($pf->an('beitraege'))
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Meine Beiträge</h2>
            <p class="text-sm text-zinc-600">Beitragsvereinbarung, berechnete Beiträge und Zahlungsstand ansehen. <a href="{{ route('portal.beitraege') }}" class="underline">Zu meinen Beiträgen</a></p>
        </section>
    @endif

    @if ($pf->an('auslagen'))
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Meine Auslagen</h2>
            <p class="text-sm text-zinc-600">Auslagen mit Belegfoto einreichen und den Stand ansehen. <a href="{{ route('portal.auslagen') }}" class="underline">Zu meinen Auslagen</a></p>
        </section>
    @endif

    @if ($pf->an('versammlung'))
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Mitgliederversammlung</h2>
            <p class="text-sm text-zinc-600">Einladung und Tagesordnung ansehen und sich anmelden. <a href="{{ route('portal.versammlung') }}" class="underline">Zur Anmeldung</a></p>
        </section>
    @endif

    @if ($dateien > 0 && $pf->an('dateien'))
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Dateien des Vereins</h2>
            <p class="text-sm text-zinc-600">{{ $dateien === 1 ? 'Eine Datei' : $dateien.' Dateien' }} zum Herunterladen. <a href="{{ route('portal.dateien') }}" class="underline">Zu den Dateien</a></p>
        </section>
    @endif

    @if ($pf->an('spenden'))
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Spenden und Bestätigungen</h2>
            <p class="text-sm text-zinc-600">Eigene Spenden und Zuwendungsbestätigungen ansehen. <a href="{{ route('portal.spenden') }}" class="underline">Zu meinen Spenden</a></p>
        </section>
    @endif

    @if ($pf->an('veranstaltungsseite'))
        <section class="mb-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Veranstaltungen und Helferdienste</h2>
            <p class="text-sm text-zinc-600">Anmelden und einen Dienst übernehmen. <a href="{{ route('portal.veranstaltungen') }}" class="underline">Zu den Veranstaltungen</a></p>
        </section>
    @endif

    <section class="rounded bg-white p-4 shadow-sm">
        <h2 class="mb-1 text-lg font-semibold">Meine Angaben</h2>
        @if ($merkmale === [])
            <p class="text-sm text-zinc-600">Der Verein hat noch keine Angaben freigegeben, die Sie hier selbst pflegen können.</p>
        @else
            <p class="mb-3 text-sm text-zinc-600">Zusatzangaben, die Sie selbst pflegen können. Ein leeres Feld entfernt die Angabe ab dem gewählten Tag.</p>
            <div class="divide-y divide-zinc-200">
                @foreach ($merkmale as $m)
                    <form method="post" action="{{ route('portal.merkmale') }}" class="grid items-end gap-2 py-3 sm:grid-cols-[1fr_12rem_9rem_auto]">
                        @csrf
                        <input type="hidden" name="definition" value="{{ $m['definition']->id }}">
                        <div>
                            <label for="wert-{{ $m['definition']->id }}" class="block text-sm font-medium">{{ $m['definition']->bezeichnung }}</label>
                            @if ($m['definition']->erlaeuterung)
                                <p class="text-xs text-zinc-500">{{ $m['definition']->erlaeuterung }}</p>
                            @endif
                        </div>
                        @switch($m['definition']->datentyp)
                            @case('auswahl')
                                <select id="wert-{{ $m['definition']->id }}" name="wert" class="rounded border border-zinc-300 px-2 py-1.5 text-sm">
                                    <option value="">– keine Angabe –</option>
                                    @foreach ($m['definition']->auswahlwerte ?? [] as $auswahl)
                                        <option value="{{ $auswahl }}" @selected($m['wert'] === $auswahl)>{{ $auswahl }}</option>
                                    @endforeach
                                </select>
                                @break
                            @case('janein')
                                <select id="wert-{{ $m['definition']->id }}" name="wert" class="rounded border border-zinc-300 px-2 py-1.5 text-sm">
                                    <option value="">– keine Angabe –</option>
                                    <option value="ja" @selected($m['wert'] === 'ja')>ja</option>
                                    <option value="nein" @selected($m['wert'] === 'nein')>nein</option>
                                </select>
                                @break
                            @case('datum')
                                <input id="wert-{{ $m['definition']->id }}" type="date" name="wert" value="{{ $m['wert'] }}" class="rounded border border-zinc-300 px-2 py-1.5 text-sm">
                                @break
                            @case('zahl')
                                <input id="wert-{{ $m['definition']->id }}" type="text" inputmode="decimal" name="wert" value="{{ $m['anzeige'] }}" class="rounded border border-zinc-300 px-2 py-1.5 text-sm">
                                @break
                            @default
                                <input id="wert-{{ $m['definition']->id }}" type="text" name="wert" value="{{ $m['wert'] }}" maxlength="500" class="rounded border border-zinc-300 px-2 py-1.5 text-sm">
                        @endswitch
                        <label class="text-xs text-zinc-600">Gilt ab
                            <input type="date" name="ab" value="{{ now()->toDateString() }}" min="{{ now()->toDateString() }}" required class="mt-0.5 block w-full rounded border border-zinc-300 px-2 py-1.5 text-sm">
                        </label>
                        <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Speichern</button>
                    </form>
                @endforeach
            </div>
        @endif
    </section>

    @if ($pf->an('kennwort'))
        <section class="mt-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Kennwort</h2>
            {{-- Vorher „der Anmeldelink geht immer“: klang, als liefe der Link nie ab (27.11.2026) --}}
            <p class="mb-3 text-sm text-zinc-600">
                @if ($pf->an('anmeldelink'))
                    Ein Kennwort brauchen Sie nicht. Sie können sich jederzeit auch mit einem Anmeldelink per E-Mail anmelden; jeder Link gilt {{ \App\Portal\Portalzugang::ANMELDELINK_MINUTEN }} Minuten und nur einmal.
                @endif
                Möchten Sie ein Kennwort festlegen oder ändern, schicken wir Ihnen dafür einen Link (gültig {{ \App\Portal\Portalzugang::KENNWORTLINK_MINUTEN }} Minuten).
            </p>
            <form method="post" action="{{ route('portal.kennwort.anfordern') }}">
                @csrf
                <button type="submit" class="rounded border border-zinc-900 px-3 py-1.5 text-sm">Link zum Kennwort schicken</button>
            </form>
        </section>
    @endif
</x-portal-rahmen>

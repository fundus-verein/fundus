@php
    $feld = 'w-full rounded border border-zinc-300 px-2 py-1.5 text-sm';
    $felder = ['strasse' => 'Straße', 'hausnummer' => 'Hausnummer', 'adresszusatz' => 'Adresszusatz (optional)', 'plz' => 'Postleitzahl', 'ort' => 'Ort', 'land' => 'Land (Kürzel)'];
    // Ohne Anschrift: ein leeres Formular, das eine Wohnanschrift anlegt
    $formulare = $anschriften === [] ? [['id' => null, 'art' => null, 'werte' => []]] : $anschriften;
    // Eingaben nach einem Fehler nur im Formular der Anschrift zeigen, die gesendet wurde
    // Einzelne Funktionen schaltet der Verein ab (App\Portal\Portalfunktionen, 15.2)
    $pf = app(\App\Portal\Portalfunktionen::class);
    $alt = fn (array $a): bool => old('anschrift_id') !== null && (string) old('anschrift_id') === (string) $a['id'];
@endphp
<x-portal-rahmen titel="Meine Kontaktdaten">
    <h1 class="mb-4 text-xl font-semibold">Meine Kontaktdaten</h1>
    <p class="mb-4 text-sm"><a href="{{ route('portal.start') }}" class="underline">← Zur Übersicht</a></p>

    @if ($pruefung !== null && $abfrage !== null && $pf->an('anschrift_aendern'))
        <section class="mb-4 rounded border border-amber-300 bg-amber-50 p-4" aria-labelledby="pruefung-titel">
            <h2 id="pruefung-titel" class="mb-1 text-lg font-semibold">Bitte prüfen Sie Ihre Anschrift</h2>
            <p class="mb-3 text-sm">
                @if ($pruefung->ergebnis === \App\Adressen\Abgleichergebnis::NichtGefunden)
                    Diese Anschrift steht nicht im Kartenauszug ({{ $quelle }}). Ein Tippfehler ist möglich.
                @elseif ($pruefung->ergebnis === \App\Adressen\Abgleichergebnis::Unsicher)
                    Die Anschrift passt nicht eindeutig zum Kartenauszug ({{ $quelle }}). Meinten Sie …
                @else
                    Laut Kartenauszug ({{ $quelle }}) ist die Schreibweise anders:
                @endif
            </p>
            <form method="post" action="{{ route('portal.kontaktdaten.anschrift') }}" class="space-y-2">
                @csrf
                @foreach (['anschrift_id', 'strasse', 'hausnummer', 'adresszusatz', 'plz', 'ort', 'land', 'ab'] as $name)
                    <input type="hidden" name="{{ $name }}" value="{{ $abfrage[$name] ?? '' }}">
                @endforeach
                @foreach ($pruefung->vorschlaege as $i => $vorschlag)
                    @php $meine = ['strasse' => $vorschlag->strasse, 'hausnummer' => $abfrage['hausnummer'], 'plz' => $vorschlag->plz, 'ort' => $vorschlag->ort, 'land' => $abfrage['land'] ?? 'DE']; @endphp
                    <label class="flex items-start gap-2 text-sm">
                        <input type="radio" name="entscheidung" value="vorschlag-{{ $i }}" class="mt-1" @checked($i === 0) required>
                        <span>Übernehmen: <strong>{{ \App\Portal\EigeneKontaktdaten::text($meine) }}</strong></span>
                    </label>
                @endforeach
                <label class="flex items-start gap-2 text-sm">
                    <input type="radio" name="entscheidung" value="eingabe" class="mt-1" @checked($pruefung->vorschlaege === []) required>
                    <span>So lassen, wie ich es eingegeben habe: <strong>{{ \App\Portal\EigeneKontaktdaten::text($abfrage) }}</strong></span>
                </label>
                <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Anschrift ändern</button>
            </form>
        </section>
    @endif

    @if ($pf->an('anschrift_aendern'))
        <section class="rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">Anschrift</h2>
            <p class="mb-3 text-sm text-zinc-600">Hierhin schickt der Verein Post. Sie bekommen eine Bestätigung per E-Mail.</p>
            @foreach ($formulare as $a)
                <form method="post" action="{{ route('portal.kontaktdaten.anschrift') }}" class="mb-4 grid gap-2 sm:grid-cols-2">
                    @csrf
                    <input type="hidden" name="anschrift_id" value="{{ $a['id'] }}">
                    @if ($a['art'] !== null)
                        <p class="text-sm font-medium sm:col-span-2">{{ $a['art']->bezeichnung() }}</p>
                    @endif
                    @if ($adresssuche)
                        {{-- Vorschläge beim Tippen (18.7): erst das Skript (resources/js/portal.js) zeigt das Feld;
                             ohne JavaScript bleibt es verborgen und man tippt wie bisher. Das Feld hat keinen Namen und wird nie gesendet. --}}
                        <div class="relative sm:col-span-2" data-adresssuche="{{ route('portal.kontaktdaten.adressvorschlaege') }}" hidden>
                            <label for="adresssuche-{{ $loop->index }}" class="block text-sm">Anschrift suchen</label>
                            <input id="adresssuche-{{ $loop->index }}" type="text" autocomplete="off" role="combobox" aria-autocomplete="list"
                                   aria-expanded="false" aria-controls="adresssuche-liste-{{ $loop->index }}" aria-describedby="adresssuche-hilfe-{{ $loop->index }}"
                                   placeholder="Straße, Hausnummer und Ort eintippen …" class="{{ $feld }}">
                            <ul id="adresssuche-liste-{{ $loop->index }}" role="listbox" hidden
                                class="absolute left-0 right-0 z-10 mt-1 max-h-48 overflow-y-auto rounded border border-zinc-300 bg-white py-1 text-sm shadow"></ul>
                            <p id="adresssuche-hilfe-{{ $loop->index }}" class="mt-1 text-xs text-zinc-500">
                                Ein gewählter Vorschlag füllt die Felder darunter aus. Sie können alles auch selbst eintippen. Quelle: {{ $quelle }}
                            </p>
                            <p class="sr-only" aria-live="polite" data-adresssuche-status></p>
                        </div>
                    @endif
                    @foreach ($felder as $name => $titel)
                        <label class="block text-sm">{{ $titel }}
                            <input type="text" name="{{ $name }}" value="{{ $alt($a) ? old($name) : ($a['werte'][$name] ?? ($name === 'land' ? 'DE' : '')) }}" class="{{ $feld }}"
                                   maxlength="{{ $name === 'land' ? 2 : 120 }}" @required(in_array($name, ['strasse', 'hausnummer', 'plz', 'ort'], true))>
                        </label>
                    @endforeach
                    <label class="block text-sm">Gilt ab
                        <input type="date" name="ab" value="{{ $alt($a) ? old('ab', $heute) : $heute }}" min="{{ $heute }}" required class="{{ $feld }}">
                    </label>
                    <div class="flex items-end">
                        <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Anschrift speichern</button>
                    </div>
                </form>
            @endforeach
        </section>
    @endif

    @if ($pf->an('email_aendern'))
        <section class="mt-4 rounded bg-white p-4 shadow-sm">
            <h2 class="mb-1 text-lg font-semibold">E-Mail-Adresse</h2>
            <p class="mb-3 text-sm text-zinc-600">
                Aktuell: <strong>{{ $email ?? 'keine hinterlegt' }}</strong>. Mit dieser Adresse melden Sie sich im Portal an.
                Eine neue Adresse gilt erst, wenn Sie den Link bestätigen, den wir an sie schicken. Ihre bisherige Adresse erfährt davon.
            </p>
            @if ($emailNurVerwaltung)
                <p class="text-sm text-zinc-700">Ihr Zugang hat eine Aufgabe in der Verwaltung. Ihre E-Mail-Adresse ändert deshalb die Mitgliederverwaltung, nicht das Portal.</p>
            @else
                <form method="post" action="{{ route('portal.kontaktdaten.email') }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    <label class="block text-sm">Neue E-Mail-Adresse
                        <input type="email" name="neue_email" value="{{ old('neue_email') }}" required maxlength="254" autocomplete="email" class="{{ $feld }} sm:w-72">
                    </label>
                    <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Bestätigungslink schicken</button>
                </form>
            @endif
        </section>
    @endif

    @if ($pf->an('bank_aendern'))
        <section class="mt-4 rounded bg-white p-4 shadow-sm" id="bank">
            <h2 class="mb-1 text-lg font-semibold">Bankverbindung</h2>
            <p class="mb-3 text-sm text-zinc-600">
                Aktuell:
                @if ($bank['iban'] !== null)
                    <strong>{{ \App\Lastschrift\Kontoaenderungen::maskiert($bank['iban']) }}</strong>@if ($bank['kontoinhaber'] !== null), Kontoinhaber {{ $bank['kontoinhaber'] }}@endif
                @else
                    <strong>keine hinterlegt</strong>
                @endif
                . Eine neue IBAN braucht ein neues Lastschriftmandat, das Sie unten bestätigen.
            </p>
            @if ($bank['offen'] !== null)
                <p class="rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm">
                    Ihr Antrag vom {{ date('d.m.Y', strtotime($bank['offen']->eingegangen_am)) }} wird noch vom Verein geprüft. Bis dahin gilt Ihre bisherige Bankverbindung.
                </p>
            @elseif (! $bankMoeglich)
                <p class="text-sm">Eine neue Bankverbindung können Sie hier zurzeit nicht eintragen. Bitte melden Sie sich beim Verein.</p>
            @else
                <form method="post" action="{{ route('portal.kontaktdaten.bank') }}" class="grid gap-3 sm:grid-cols-2">
                    @csrf
                    <label class="block text-sm">IBAN
                        <input type="text" name="iban" value="{{ old('iban') }}" required maxlength="42" autocomplete="off" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">BIC (optional)
                        <input type="text" name="bic" value="{{ old('bic') }}" maxlength="11" autocomplete="off" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">Kontoinhaber, falls abweichend
                        <input type="text" name="kontoinhaber" value="{{ old('kontoinhaber') }}" maxlength="70" autocomplete="off" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">Gilt ab
                        <input type="date" name="ab" value="{{ old('ab', $heute) }}" min="{{ $heute }}" required class="{{ $feld }}">
                    </label>
                    <div class="rounded border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm whitespace-pre-line sm:col-span-2">{{ $wortlaut }}</div>
                    <label class="flex items-start gap-2 text-sm sm:col-span-2">
                        <input type="checkbox" name="mandat_bestaetigung" value="1" class="mt-1" @checked(old('mandat_bestaetigung'))>
                        <span>Ich habe den Text oben gelesen und erteile das SEPA-Lastschriftmandat für diese Bankverbindung. Das bisherige Mandat endet an dem Tag, ab dem die neue Bankverbindung gilt.</span>
                    </label>
                    <div>
                        <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Neue Bankverbindung beantragen</button>
                    </div>
                </form>
            @endif
        </section>
    @endif
</x-portal-rahmen>

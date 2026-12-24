<x-formular-rahmen titel="Mitgliedsantrag">
    @php
        $feld = 'mt-1 w-full rounded border border-zinc-300 px-2 py-1.5';
        $euro = \App\Support\Anzeige::euro(...);
    @endphp
    <section class="rounded bg-white p-4 shadow-sm">
        <h1 class="mb-2 text-lg font-semibold">Mitglied werden</h1>
        <p class="mb-4 text-sm text-zinc-700">Nach dem Absenden schicken wir Ihnen einen Link, mit dem Sie Ihre E-Mail-Adresse bestätigen. <strong>Erst danach geht Ihr Antrag beim Verein ein.</strong> Über die Aufnahme entscheidet der Verein; Sie hören von uns.</p>

        @include('formulare.partials.einleitung', ['art' => 'mitgliedsantrag'])
        <p class="mb-4 text-sm">Lieber auf Papier? <a href="{{ route('formulare.papier', 'mitgliedsantrag') }}" class="underline">Formular zum Ausdrucken (PDF)</a></p>
        @if ($arten === [])
            {{-- Kein Fehler des Besuchers: Der Verein hat keine Mitgliedsart für den Antrag freigegeben (6.1) --}}
            <p class="rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm">Zurzeit können Sie die Mitgliedschaft hier nicht beantragen. Bitte wenden Sie sich direkt an den Verein.</p>
        @else
        <form method="post" action="{{ route('formulare.mitgliedsantrag') }}" class="space-y-4">
            @csrf
            {{-- Spamschutz ohne Drittdienst (15.4): versteckt für Menschen, sichtbar für Automaten --}}
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label>Webseite (bitte leer lassen)
                    <input type="text" name="{{ \App\Formulare\Formularschutz::FALLENFELD }}" tabindex="-1" autocomplete="off">
                </label>
            </div>
            <input type="hidden" name="{{ \App\Formulare\Formularschutz::ZEITFELD }}" value="{{ $zeitstempel }}">

            <fieldset class="space-y-3">
                <legend class="font-semibold">Ihre Angaben</legend>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block text-sm">Vorname
                        <input type="text" name="vorname" value="{{ old('vorname') }}" required maxlength="100" autocomplete="given-name" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">Nachname
                        <input type="text" name="nachname" value="{{ old('nachname') }}" required maxlength="100" autocomplete="family-name" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">Geburtsdatum
                        <input type="date" name="geburtsdatum" value="{{ old('geburtsdatum') }}" required autocomplete="bday" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">E-Mail-Adresse
                        <input type="email" name="email" value="{{ old('email') }}" required maxlength="254" autocomplete="email" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">Straße
                        <input type="text" name="strasse" value="{{ old('strasse') }}" required maxlength="120" autocomplete="address-line1" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">Hausnummer
                        <input type="text" name="hausnummer" value="{{ old('hausnummer') }}" required maxlength="20" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">PLZ
                        <input type="text" name="plz" value="{{ old('plz') }}" required maxlength="10" autocomplete="postal-code" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">Ort
                        <input type="text" name="ort" value="{{ old('ort') }}" required maxlength="100" autocomplete="address-level2" class="{{ $feld }}">
                    </label>
                    <label class="block text-sm">Telefon (optional)
                        <input type="tel" name="telefon" value="{{ old('telefon') }}" maxlength="40" autocomplete="tel" class="{{ $feld }}">
                    </label>
                </div>
            </fieldset>

            <fieldset class="space-y-3">
                <legend class="font-semibold">Mitgliedschaft und Beitrag</legend>
                @if (count($arten) === 1)
                    @php($einzige = reset($arten))
                    <p class="text-sm">Sie beantragen die Mitgliedschaft als <strong>{{ $einzige['bezeichnung'] }}</strong>{{ $einzige['mindest'] !== null ? ' (Mindestbeitrag '.$euro($einzige['mindest']).' im Jahr)' : '' }}.</p>
                @else
                    <label class="block text-sm">Art der Mitgliedschaft
                        <select name="mitgliedsart_id" required class="{{ $feld }}">
                            <option value="">Bitte wählen</option>
                            @foreach ($arten as $id => $art)
                                <option value="{{ $id }}" @selected((string) old('mitgliedsart_id') === (string) $id)>
                                    {{ $art['bezeichnung'] }}@if ($art['mindest'] !== null) – Mindestbeitrag {{ $euro($art['mindest']) }} im Jahr @endif
                                </option>
                            @endforeach
                        </select>
                    </label>
                @endif
                @if (collect($arten)->contains(fn ($a) => $a['mindest'] !== null))
                    <label class="block text-sm">Ihr Jahresbeitrag in € (mindestens der Mindestbeitrag Ihrer Mitgliedsart)
                        <input type="text" inputmode="decimal" name="jahresbeitrag" value="{{ old('jahresbeitrag') }}" maxlength="12" class="{{ $feld }}" placeholder="z. B. 24,00">
                    </label>
                @endif
                <p class="text-sm text-zinc-600">Der Beitrag wird jährlich erhoben.</p>
            </fieldset>

            @if ($mandatMoeglich)
                <fieldset class="space-y-3">
                    <legend class="font-semibold">Beitrag per Lastschrift (SEPA-Mandat, freiwillig)</legend>
                    <p class="text-sm text-zinc-700">Wenn Sie nichts ankreuzen, melden wir uns wegen der Zahlung bei Ihnen.</p>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="mandat" value="1" class="mt-1" @checked(old('mandat'))>
                        <span>Ich möchte den Beitrag per SEPA-Lastschrift zahlen.</span>
                    </label>
                    @if ($errors->any() && old('mandat'))
                        {{-- Bankdaten legt Fundus nach einem Fehler nicht in die Sitzung (bootstrap/app.php, dontFlash) --}}
                        <p class="rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm">Kontoinhaber, IBAN und BIC speichern wir zu Ihrem Schutz nicht zwischen. <strong>Bitte tragen Sie sie noch einmal ein.</strong></p>
                    @endif
                    <div class="grid gap-3 sm:grid-cols-2">
                        <label class="block text-sm">Kontoinhaber
                            <input type="text" name="kontoinhaber" maxlength="70" autocomplete="off" class="{{ $feld }}">
                        </label>
                        <label class="block text-sm">IBAN
                            <input type="text" name="iban" maxlength="42" autocomplete="off" class="{{ $feld }}">
                        </label>
                        <label class="block text-sm">BIC (optional)
                            <input type="text" name="bic" maxlength="11" autocomplete="off" class="{{ $feld }}">
                        </label>
                    </div>
                    <div class="rounded border border-zinc-300 bg-zinc-50 px-3 py-2 text-sm whitespace-pre-line">{{ $mandatstext }}</div>
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="mandat_bestaetigung" value="1" class="mt-1" @checked(old('mandat_bestaetigung'))>
                        <span>Ich habe den Text oben gelesen und erteile das SEPA-Lastschriftmandat.</span>
                    </label>
                </fieldset>
            @endif

            <fieldset class="space-y-2">
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="satzung" value="1" required class="mt-1" @checked(old('satzung'))>
                    <span>Ich erkenne die <a href="{{ route('formulare.regelwerke') }}" class="underline" target="_blank" rel="noopener">Satzung des Vereins</a> an.</span>
                </label>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="datenschutz" value="1" required class="mt-1" @checked(old('datenschutz'))>
                    <span>Ich habe die <a href="{{ route('formulare.datenschutz') }}" class="underline" target="_blank" rel="noopener">Datenschutzhinweise</a> gelesen. Der Verein verarbeitet meine Angaben, um meine Mitgliedschaft zu führen.</span>
                </label>
            </fieldset>

            @include('formulare.partials.erklaerung', ['art' => 'mitgliedsantrag'])
            <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Antrag absenden</button>
        </form>
        @endif
    </section>
</x-formular-rahmen>

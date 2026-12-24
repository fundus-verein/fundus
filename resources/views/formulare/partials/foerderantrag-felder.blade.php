{{--
    Felder des öffentlichen Förderantrags (App\Formulare\Foerderantragsformular), gemeinsam für das neue Formular
    und die Bearbeitung eines Entwurfs. $angaben: gespeicherte Werte (Entwurf) oder leer; $emailFest: die Adresse
    ist bestätigt (Link aus der E-Mail) und lässt sich nicht mehr ändern.
--}}
@php
    $feld = 'mt-1 w-full rounded border border-zinc-300 px-2 py-1.5';
    $angaben = $angaben ?? [];
@endphp
    <fieldset class="space-y-3">
        <legend class="font-semibold">Wer stellt den Antrag?</legend>
        <div class="space-y-1 text-sm" id="antragsteller_art">
            @foreach (\App\Formulare\Foerderantragsformular::ANTRAGSTELLER as $wert => $text)
                <label class="flex items-center gap-2">
                    <input type="radio" name="antragsteller_art" value="{{ $wert }}" @checked(old('antragsteller_art', $angaben['antragsteller_art'] ?? 'organisation') === $wert) required>
                    {{ $text }}
                </label>
            @endforeach
        </div>
        <label class="block text-sm">Name der Organisation (nur bei Organisationen)
            <input type="text" name="organisation" value="{{ old('organisation', $angaben['organisation'] ?? null) }}" maxlength="200" class="{{ $feld }}" placeholder="z. B. Grundschule am Park">
        </label>
        <div class="grid gap-3 sm:grid-cols-2">
            <label class="block text-sm">Vorname (Ansprechperson)
                <input type="text" name="vorname" value="{{ old('vorname', $angaben['vorname'] ?? null) }}" required maxlength="100" autocomplete="given-name" class="{{ $feld }}">
            </label>
            <label class="block text-sm">Nachname (Ansprechperson)
                <input type="text" name="nachname" value="{{ old('nachname', $angaben['nachname'] ?? null) }}" required maxlength="100" autocomplete="family-name" class="{{ $feld }}">
            </label>
            <label class="block text-sm">E-Mail-Adresse
                <input type="email" @if ($emailFest ?? false) value="{{ $angaben['email'] ?? '' }}" disabled @else name="email" value="{{ old('email', $angaben['email'] ?? null) }}" required @endif maxlength="254" autocomplete="email" class="{{ $feld }}">
            </label>
            <label class="block text-sm">Telefon (optional)
                <input type="tel" name="telefon" value="{{ old('telefon', $angaben['telefon'] ?? null) }}" maxlength="40" autocomplete="tel" class="{{ $feld }}">
            </label>
            <label class="block text-sm">Straße (optional)
                <input type="text" name="strasse" value="{{ old('strasse', $angaben['strasse'] ?? null) }}" maxlength="120" autocomplete="address-line1" class="{{ $feld }}">
            </label>
            <label class="block text-sm">Hausnummer
                <input type="text" name="hausnummer" value="{{ old('hausnummer', $angaben['hausnummer'] ?? null) }}" maxlength="20" class="{{ $feld }}">
            </label>
            <label class="block text-sm">PLZ
                <input type="text" name="plz" value="{{ old('plz', $angaben['plz'] ?? null) }}" maxlength="10" autocomplete="postal-code" class="{{ $feld }}">
            </label>
            <label class="block text-sm">Ort
                <input type="text" name="ort" value="{{ old('ort', $angaben['ort'] ?? null) }}" maxlength="100" autocomplete="address-level2" class="{{ $feld }}">
            </label>
        </div>
    </fieldset>

    <fieldset class="space-y-3">
        <legend class="font-semibold">Das Vorhaben</legend>
        <label class="block text-sm">Art der Förderung
            <select name="antragsart_id" required class="{{ $feld }}">
                @foreach ($antragsarten as $id => $bezeichnung)
                    <option value="{{ $id }}" @selected((string) old('antragsart_id', $angaben['antragsart_id'] ?? '') === (string) $id)>{{ $bezeichnung }}</option>
                @endforeach
            </select>
        </label>
        <label class="block text-sm">Titel des Vorhabens
            <input type="text" name="titel" value="{{ old('titel', $angaben['titel'] ?? null) }}" required maxlength="200" class="{{ $feld }}">
        </label>
        <label class="block text-sm">Beschreibung
            <textarea name="beschreibung" required rows="6" maxlength="5000" class="{{ $feld }}">{{ old('beschreibung', $angaben['beschreibung'] ?? null) }}</textarea>
        </label>
        <label class="block text-sm">Zielgruppe (optional)
            <input type="text" name="zielgruppe" value="{{ old('zielgruppe', $angaben['zielgruppe'] ?? null) }}" maxlength="200" class="{{ $feld }}" placeholder="z. B. Klassen 3 und 4">
        </label>
        <div class="grid gap-3 sm:grid-cols-3">
            <label class="block text-sm">Vorhaben von (optional)
                <input type="date" name="zeitraum_ab" value="{{ old('zeitraum_ab', $angaben['zeitraum_ab'] ?? null) }}" class="{{ $feld }}">
            </label>
            <label class="block text-sm">Vorhaben bis (optional)
                <input type="date" name="zeitraum_bis" value="{{ old('zeitraum_bis', $angaben['zeitraum_bis'] ?? null) }}" class="{{ $feld }}">
            </label>
            <label class="block text-sm">Beantragter Betrag in € (optional)
                <input type="text" inputmode="decimal" name="betrag" value="{{ old('betrag', $angaben['betrag'] ?? null) }}" maxlength="14" class="{{ $feld }}" placeholder="z. B. 450,00">
            </label>
        </div>
        <label class="block text-sm">Kosten- und Finanzierungsplan (optional)
            <textarea name="finanzierungsplan" rows="4" maxlength="3000" class="{{ $feld }}">{{ old('finanzierungsplan', $angaben['finanzierungsplan'] ?? null) }}</textarea>
        </label>
    </fieldset>

    <label class="flex items-start gap-2 text-sm">
        <input type="checkbox" name="datenschutz" value="1" required class="mt-1" @checked(old('datenschutz', $angaben['datenschutz'] ?? null))>
        <span>Ich habe die <a href="{{ route('formulare.datenschutz') }}" class="underline" target="_blank" rel="noopener">Datenschutzhinweise</a> gelesen. Der Verein verarbeitet meine Angaben, um über den Antrag zu entscheiden.</span>
    </label>
    @include('formulare.partials.erklaerung', ['art' => 'foerderantrag'])

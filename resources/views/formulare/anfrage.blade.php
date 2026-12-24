@php($feld = 'mt-1 w-full rounded border border-zinc-300 px-2 py-1.5')
<x-formular-rahmen :titel="['kontakt' => 'Kontakt', 'spende' => 'Spenden', 'veranstaltung' => 'Anmeldung'][$art]">
    <section class="rounded bg-white p-4 shadow-sm">
        @if ($art === 'kontakt')
            <h1 class="mb-2 text-lg font-semibold">Schreiben Sie uns</h1>
        @elseif ($art === 'spende')
            <h1 class="mb-2 text-lg font-semibold">Spenden</h1>
            <p class="mb-2 text-sm text-zinc-700">Hier kündigen Sie Ihre Spende an. Nach der Bestätigung zeigen wir Ihnen unser Konto und einen QR-Code für die Überweisung; abgebucht wird nichts.</p>
        @else
            <h1 class="mb-1 text-lg font-semibold">Anmeldung: {{ $veranstaltung->bezeichnung }}</h1>
            <p class="mb-2 text-sm text-zinc-700">{{ date('d.m.Y, H:i', strtotime($veranstaltung->beginn)) }} Uhr{{ $veranstaltung->ort ? ', '.$veranstaltung->ort : '' }}. Sind alle Plätze vergeben, kommen Sie auf die Warteliste. Wir löschen Ihre Anmeldedaten kurz nach der Veranstaltung.</p>
        @endif
        <p class="mb-4 text-sm text-zinc-700">Nach dem Absenden schicken wir Ihnen einen Link, mit dem Sie Ihre E-Mail-Adresse bestätigen. <strong>Erst danach geht Ihre Eingabe beim Verein ein.</strong></p>

        @include('formulare.partials.einleitung', ['art' => $art])
        @if ($art === 'spende')
        <p class="mb-4 text-sm">Lieber auf Papier? <a href="{{ route('formulare.papier', 'spende') }}" class="underline">Formular zum Ausdrucken (PDF)</a></p>
        @endif
        <form method="post" action="{{ $art === 'veranstaltung' ? route('formulare.veranstaltung', ['veranstaltung' => $veranstaltung->id]) : route('formulare.'.$art) }}" class="space-y-4">
            @csrf
            {{-- Spamschutz ohne Drittdienst (15.4): versteckt für Menschen, sichtbar für Automaten --}}
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label>Webseite (bitte leer lassen)
                    <input type="text" name="{{ \App\Formulare\Formularschutz::FALLENFELD }}" tabindex="-1" autocomplete="off">
                </label>
            </div>
            <input type="hidden" name="{{ \App\Formulare\Formularschutz::ZEITFELD }}" value="{{ $zeitstempel }}">

            <div class="grid gap-3 sm:grid-cols-2">
                <label class="block text-sm">Vorname<input type="text" name="vorname" value="{{ old('vorname') }}" required maxlength="100" autocomplete="given-name" class="{{ $feld }}"></label>
                <label class="block text-sm">Nachname<input type="text" name="nachname" value="{{ old('nachname') }}" required maxlength="100" autocomplete="family-name" class="{{ $feld }}"></label>
                <label class="block text-sm">E-Mail-Adresse<input type="email" name="email" value="{{ old('email') }}" required maxlength="254" autocomplete="email" class="{{ $feld }}"></label>
                <label class="block text-sm">Telefon (optional)<input type="tel" name="telefon" value="{{ old('telefon') }}" maxlength="40" autocomplete="tel" class="{{ $feld }}"></label>
            </div>
            @if ($art === 'kontakt')
                <label class="block text-sm">Betreff<input type="text" name="titel" value="{{ old('titel') }}" required maxlength="200" class="{{ $feld }}"></label>
                <label class="block text-sm">Nachricht<textarea name="beschreibung" required maxlength="5000" rows="7" class="{{ $feld }}">{{ old('beschreibung') }}</textarea></label>
            @elseif ($art === 'spende')
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block text-sm">Betrag in €<input type="text" inputmode="decimal" name="betrag" value="{{ old('betrag') }}" required maxlength="12" placeholder="z. B. 50,00" class="{{ $feld }}"></label>
                    <label class="block text-sm">Wofür (optional)<input type="text" name="spendenzweck" value="{{ old('spendenzweck') }}" maxlength="200" class="{{ $feld }}"></label>
                </div>
                <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="bescheinigung" value="1" class="mt-1" @checked(old('bescheinigung'))><span>Ich möchte eine Zuwendungsbestätigung. Dafür brauchen wir Ihre Anschrift.</span></label>
                <div class="grid gap-3 sm:grid-cols-2">
                    <label class="block text-sm">Straße<input type="text" name="strasse" value="{{ old('strasse') }}" maxlength="120" autocomplete="address-line1" class="{{ $feld }}"></label>
                    <label class="block text-sm">Hausnummer<input type="text" name="hausnummer" value="{{ old('hausnummer') }}" maxlength="20" class="{{ $feld }}"></label>
                    <label class="block text-sm">PLZ<input type="text" name="plz" value="{{ old('plz') }}" maxlength="10" autocomplete="postal-code" class="{{ $feld }}"></label>
                    <label class="block text-sm">Ort<input type="text" name="ort" value="{{ old('ort') }}" maxlength="100" autocomplete="address-level2" class="{{ $feld }}"></label>
                </div>
            @else
                <label class="block text-sm">Wie viele Personen kommen?<input type="number" name="personen" value="{{ old('personen', 1) }}" required min="1" max="20" class="{{ $feld }}"></label>
            @endif
            <label class="flex items-start gap-2 text-sm"><input type="checkbox" name="datenschutz" value="1" required class="mt-1"><span>Ich habe die <a href="{{ route('formulare.datenschutz') }}" class="underline" target="_blank">Datenschutzhinweise</a> gelesen.</span></label>
            @include('formulare.partials.erklaerung', ['art' => $art])
            <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Absenden</button>
        </form>
    </section>
</x-formular-rahmen>

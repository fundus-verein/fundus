<x-formular-rahmen titel="Förderantrag">
    <section class="rounded bg-white p-4 shadow-sm">
        <h1 class="mb-2 text-lg font-semibold">Förderantrag</h1>
        <p class="mb-3 text-sm text-zinc-700">Der Verein fördert Vorhaben von Schulen, Gruppen und Einzelpersonen; Sie müssen kein Mitglied sein. Nach dem Absenden schicken wir Ihnen einen Link, mit dem Sie Ihre E-Mail-Adresse bestätigen. <strong>Erst danach geht Ihr Antrag beim Verein ein.</strong></p>
        <p class="mb-4 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm">Bitte machen Sie keine Angaben zu Gesundheit oder anderen besonders schützenswerten Daten, auch nicht zu einzelnen Kindern. Ihre Bankverbindung brauchen wir erst, wenn der Antrag bewilligt ist.</p>

        @include('formulare.partials.einleitung', ['art' => 'foerderantrag'])
        <p class="mb-4 text-sm">Lieber auf Papier? <a href="{{ route('formulare.papier', 'foerderantrag') }}" class="underline">Formular zum Ausdrucken (PDF)</a></p>
        <form method="post" action="{{ route('formulare.foerderantrag') }}" class="space-y-4">
            @csrf
            {{-- Spamschutz ohne Drittdienst (15.4): versteckt für Menschen, sichtbar für Automaten --}}
            <div class="absolute -left-[9999px]" aria-hidden="true">
                <label>Webseite (bitte leer lassen)
                    <input type="text" name="{{ \App\Formulare\Formularschutz::FALLENFELD }}" tabindex="-1" autocomplete="off">
                </label>
            </div>
            <input type="hidden" name="{{ \App\Formulare\Formularschutz::ZEITFELD }}" value="{{ $zeitstempel }}">

            @include('formulare.partials.foerderantrag-felder')

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" name="aktion" value="absenden" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Antrag absenden</button>
                {{-- Zwischenspeichern (13.3): ohne Pflichtfelder, nur mit E-Mail-Adresse; der Link kommt per Mail --}}
                <button type="submit" name="aktion" value="entwurf" formnovalidate class="rounded border border-zinc-400 px-3 py-1.5 text-sm">Als Entwurf speichern</button>
            </div>
            <p class="text-xs text-zinc-600">Mit einem Entwurf können Sie später weitermachen und Anlagen (PDF, Foto) hochladen: Wir schicken Ihnen dazu einen persönlichen Link an die angegebene E-Mail-Adresse.</p>
        </form>
    </section>
</x-formular-rahmen>

{{--
    Entwurf des Förderantrags weiterbearbeiten (App\Http\Controllers\Formulare\Foerderantragsentwurf, Fachkonzept 13.3).
    Zugang nur über den Link aus der E-Mail. Ein einziges Formular: Speichern, Hochladen, Entfernen und Einreichen
    laufen über den Knopf („aktion“), damit beim Hochladen keine Eingabe verloren geht.
--}}
<x-formular-rahmen titel="Entwurf Förderantrag">
    <section class="rounded bg-white p-4 shadow-sm">
        <h1 class="mb-2 text-lg font-semibold">Förderantrag: Ihr Entwurf</h1>
        @if (session('gespeichert'))
            <p role="status" class="mb-3 rounded border border-green-300 bg-green-50 px-3 py-2 text-sm">Gespeichert. Der Entwurf bleibt bis zum {{ \Illuminate\Support\Carbon::parse($entwurf['gueltig_bis'])->timezone(config('app.timezone'))->format('d.m.Y') }} erhalten, jedes Speichern verlängert die Frist.</p>
        @endif
        <p class="mb-3 text-sm text-zinc-700"><strong>Beim Verein ist noch nichts eingegangen.</strong> Sie können den Entwurf beliebig oft speichern. Erst mit „Antrag einreichen“ geht er an den Verein; dafür müssen alle Pflichtfelder ausgefüllt sein. Ihre E-Mail-Adresse ist durch den Link bestätigt.</p>
        <p class="mb-4 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm">Bitte machen Sie keine Angaben zu Gesundheit oder anderen besonders schützenswerten Daten, auch nicht zu einzelnen Kindern, und laden Sie solche Unterlagen nicht hoch. Ihre Bankverbindung brauchen wir erst, wenn der Antrag bewilligt ist.</p>

        <form method="post" action="{{ route('formulare.entwurf', ['token' => $token]) }}" enctype="multipart/form-data" class="space-y-4">
            @csrf
            {{-- Der erste Knopf gilt bei der Eingabetaste: Das soll „Speichern“ sein, nie „Entfernen“ oder „Einreichen“ --}}
            <button type="submit" name="aktion" value="speichern" formnovalidate tabindex="-1" class="sr-only">Entwurf speichern</button>

            @include('formulare.partials.foerderantrag-felder', ['emailFest' => true])

            <fieldset class="space-y-2">
                <legend class="font-semibold">Anlagen</legend>
                <p class="text-sm text-zinc-700">Zum Beispiel Kostenvoranschläge, Angebote, ein Finanzierungsplan oder ein Nachweis, dass Ihre Einrichtung gemeinnützig ist. Erlaubt sind PDF, JPEG und PNG, höchstens {{ $hoechstens['anzahl'] }} Dateien mit je {{ $hoechstens['mb'] }} MB.</p>
                @if ($entwurf['anlagen'] !== [])
                    <ul class="divide-y divide-zinc-200 rounded border border-zinc-200 text-sm">
                        @foreach ($entwurf['anlagen'] as $anlage)
                            <li class="flex items-center justify-between gap-3 px-3 py-1.5">
                                <span>{{ $anlage['dateiname'] }} <span class="text-zinc-500">({{ number_format($anlage['groesse'] / 1024, $anlage['groesse'] >= 1048576 ? 1 : 0, ',', '.') }} {{ $anlage['groesse'] >= 1048576 ? 'MB' : 'KB' }}, {{ $anlage['mime'] === 'application/pdf' ? 'PDF' : 'Bild' }})</span></span>
                                <button type="submit" name="aktion" value="entfernen_{{ $anlage['id'] }}" formnovalidate class="text-red-700 underline">entfernen</button>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-sm text-zinc-500">Noch keine Anlagen.</p>
                @endif
                <label class="block text-sm">Dateien hinzufügen (wird mit „Entwurf speichern“ hochgeladen)
                    <input type="file" name="anlagen[]" multiple accept="application/pdf,image/jpeg,image/png" class="mt-1 block w-full text-sm">
                </label>
            </fieldset>

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" name="aktion" value="speichern" formnovalidate class="rounded border border-zinc-400 px-3 py-1.5 text-sm">Entwurf speichern</button>
                <button type="submit" name="aktion" value="einreichen" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">Antrag einreichen</button>
            </div>
        </form>
    </section>
</x-formular-rahmen>

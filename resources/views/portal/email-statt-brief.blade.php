{{-- Seite hinter dem QR-Code auf Briefen (Fachkonzept 15.2, 11.4, 8.2), ohne Anmeldung: ein Code, der nach E-Mail und
     Lastschrift fragt (25.11.2026), aber nur nach dem, was für die Person passt. Kein Häkchen ist vorbelegt (15.4).
     Der Name erscheint nur gekürzt, damit ein gefundener Code wenig verrät. --}}
@php
    $feld = 'mt-1 w-full rounded border border-zinc-300 px-2 py-1.5';
    $nichts = $angebot !== null && ! $angebot['email'] && ! $angebot['mandat'];
@endphp
<x-portal-rahmen titel="Post und Beitrag">
    <section class="max-w-md rounded bg-white p-4 shadow-sm">
        <h1 class="mb-3 text-lg font-semibold">{{ match (true) {
            $angebot === null || $nichts => 'Post und Beitrag umstellen',
            $angebot['email'] && $angebot['mandat'] => 'Post per E-Mail, Beitrag per Lastschrift?',
            $angebot['mandat'] => 'Beitrag lieber per Lastschrift?',
            default => 'Post lieber per E-Mail?',
        } }}</h1>
        @if ($kurzname !== null)
            <p class="mb-3 rounded border border-zinc-200 bg-zinc-50 px-3 py-2 text-sm">Code für: <strong>{{ $kurzname }}</strong></p>
        @elseif ($ungueltig)
            <p role="alert" class="mb-3 rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm">Diesen Code kennen wir nicht, oder er ist abgelaufen oder schon benutzt. Bitte prüfen Sie ihn.</p>
        @endif
        @if ($nichts)
            <p class="text-sm text-zinc-700">Für Sie ist hier nichts mehr offen. Ihre Einstellungen sind schon gespeichert oder werden gerade geprüft.</p>
        @else
            <form method="post" action="{{ route('portal.email-statt-brief.anfordern') }}" class="space-y-3">
                @csrf
                @if ($angebot === null)
                    <label class="block text-sm">Code aus dem Brief
                        <input type="text" name="code" value="{{ old('code', $code) }}" required autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="ABCDE-FGHJK" class="{{ $feld }} font-mono uppercase">
                    </label>
                @else
                    <input type="hidden" name="code" value="{{ $code }}">
                    <input type="hidden" name="auswahl" value="1">
                @endif
                @if ($angebot['email'] ?? false)
                    <fieldset class="space-y-2 rounded border border-zinc-200 p-3">
                        <legend class="px-1 text-sm font-semibold">Post per E-Mail</legend>
                        <label class="flex items-start gap-2 text-sm">
                            <input type="checkbox" name="einverstanden" value="1" @checked(old('einverstanden')) class="mt-1">
                            <span>Ich möchte Post vom Verein künftig per E-Mail an diese Adresse bekommen.</span>
                        </label>
                        <label class="block text-sm">E-Mail-Adresse
                            <input type="email" name="email" value="{{ old('email') }}" autocomplete="email" class="{{ $feld }}">
                        </label>
                        <p class="text-xs text-zinc-600">Sie bekommen einen Link; erst wenn Sie ihn öffnen, gilt die Umstellung. Briefe kommen dann nur noch, wenn eine Mitteilung schriftlich sein muss.</p>
                    </fieldset>
                @endif
                @if ($angebot['mandat'] ?? false)
                    <fieldset class="space-y-2 rounded border border-zinc-200 p-3">
                        <legend class="px-1 text-sm font-semibold">Beitrag per Lastschrift</legend>
                        <label class="flex items-start gap-2 text-sm">
                            <input type="checkbox" name="mandat" value="1" @checked(old('mandat')) class="mt-1">
                            <span>Ich habe den Text unten gelesen und erteile das SEPA-Lastschriftmandat.</span>
                        </label>
                        <div class="rounded border border-zinc-300 bg-zinc-50 px-3 py-2 text-xs whitespace-pre-line">{{ $wortlaut }}</div>
                        <label class="block text-sm">IBAN
                            <input type="text" name="iban" maxlength="42" autocomplete="off" class="{{ $feld }}">
                        </label>
                        <label class="block text-sm">Kontoinhaber, falls abweichend
                            <input type="text" name="kontoinhaber" value="{{ old('kontoinhaber') }}" maxlength="70" autocomplete="off" class="{{ $feld }}">
                        </label>
                        <p class="text-xs text-zinc-600">Der Verein prüft das Mandat, bevor er es nutzt. Bis dahin zahlen Sie wie bisher.</p>
                    </fieldset>
                @endif
                <button type="submit" class="rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">{{ $angebot === null ? 'Weiter' : 'Absenden' }}</button>
            </form>
        @endif
    </section>
</x-portal-rahmen>

<x-formular-rahmen titel="Spende">
    <section class="max-w-xl rounded bg-white p-4 shadow-sm">
        <h1 class="mb-3 text-lg font-semibold">Vielen Dank für Ihre Spende</h1>
        @if ($konto)
            <p class="mb-3 text-sm text-zinc-700">Bitte überweisen Sie {{ \App\Support\Anzeige::euro($betrag) }} auf unser Konto, am einfachsten mit dem QR-Code in Ihrer Banking-App:</p>
            <div class="flex flex-wrap items-center gap-4">
                <img src="{{ $konto['qr'] }}" alt="GiroCode für die Überweisung" class="h-44 w-44">
                <dl class="grid grid-cols-[7rem_1fr] gap-y-1 text-sm">
                    <dt class="text-zinc-600">Empfänger</dt><dd>{{ $konto['empfaenger'] }}</dd>
                    <dt class="text-zinc-600">IBAN</dt><dd>{{ $konto['iban'] }}</dd>
                    <dt class="text-zinc-600">Betrag</dt><dd>{{ \App\Support\Anzeige::euro($betrag) }}</dd>
                    <dt class="text-zinc-600">Zweck</dt><dd>{{ $konto['zweck'] }}</dd>
                </dl>
            </div>
        @else
            <p class="text-sm text-zinc-700">Ihre Ankündigung ist eingegangen. Wir melden uns mit unserer Bankverbindung bei Ihnen.</p>
        @endif
    </section>
</x-formular-rahmen>

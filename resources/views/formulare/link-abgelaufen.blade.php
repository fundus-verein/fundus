{{-- Signierter Link aus einer E-Mail abgelaufen oder verändert (App\Http\AbgelaufenerLink): verständlich statt „403 Invalid signature“ --}}
<x-dynamic-component :component="$rahmen" titel="Link abgelaufen">
    <section class="max-w-md rounded bg-white p-4 shadow-sm">
        <h1 class="mb-3 text-lg font-semibold">Dieser Link ist abgelaufen</h1>
        <p class="mb-3 text-sm text-zinc-700">
            Links aus unseren E-Mails gelten nur kurze Zeit und meist nur einmal, ein Anmeldelink zum Beispiel 15 Minuten.
            Vielleicht wurde der Link auch beim Kopieren abgeschnitten.
        </p>
        @if ($knopf !== null)
            <p class="mb-3 text-sm text-zinc-700">Fordern Sie einfach einen neuen an.</p>
            <a href="{{ $knopf['ziel'] }}" class="inline-block rounded bg-zinc-900 px-3 py-1.5 text-sm text-white">{{ $knopf['text'] }}</a>
        @else
            <p class="text-sm text-zinc-700">Bitte nutzen Sie den Link aus der neuesten E-Mail oder melden Sie sich beim Verein.</p>
        @endif
    </section>
</x-dynamic-component>

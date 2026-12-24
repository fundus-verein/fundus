<x-portal-rahmen titel="E-Mail unterwegs">
    <section class="max-w-md rounded bg-white p-4 shadow-sm">
        <h1 class="mb-3 text-lg font-semibold">{{ session('art') === 'mandat' ? 'Danke, Ihr Mandat ist eingegangen' : 'Bitte schauen Sie in Ihr Postfach' }}</h1>
        <p class="text-sm text-zinc-700">
            @if (in_array(session('art'), ['mandat', 'email-und-mandat'], true))
                Ihr Lastschriftmandat ist eingegangen. Der Verein prüft es und meldet sich bei Ihnen; bis dahin zahlen Sie wie bisher.
            @endif
            @if (session('art') === 'mandat')
            @elseif (in_array(session('art'), ['email-statt-brief', 'email-und-mandat'], true))
                Wir haben einen Link an die angegebene Adresse geschickt. Erst wenn Sie ihn öffnen, kommt Post per E-Mail; bis dahin bleibt alles, wie es ist.
            @elseif (session('art') === 'registrierung')
                Wenn die Adresse beim Verein hinterlegt ist, ist ein Link unterwegs. Damit legen Sie Ihr Kennwort fest; gibt es schon einen Zugang, ist es ein Anmeldelink.
            @else
                Wenn die Adresse beim Verein hinterlegt ist, ist ein Anmeldelink unterwegs.
            @endif
            @if (session('art') !== 'mandat')
                Kommt nichts an, sehen Sie bitte auch im Spam-Ordner nach oder wenden Sie sich an den Verein.
            @endif
        </p>
    </section>
    <p class="mt-6 text-sm"><a href="{{ route('portal.anmelden') }}" class="underline">Zur Anmeldung</a></p>
</x-portal-rahmen>

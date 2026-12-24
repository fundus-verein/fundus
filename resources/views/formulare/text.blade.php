<x-dynamic-component :component="request()->routeIs('portal.*') ? 'portal-rahmen' : 'formular-rahmen'" :titel="$titel">
    <section class="rounded bg-white p-4 shadow-sm">
        <h1 class="mb-3 text-lg font-semibold">{{ $titel }}</h1>
        {{-- Text des Vereins in Markdown: Zeilenumbrüche bleiben, HTML wird nicht ausgeführt (Textsatz::seite).
             E-Mail-Adressen stehen nicht im Klartext im HTML (App\Formulare\Emailschutz, 27.11.2026). --}}
        <div class="fliesstext text-sm text-zinc-800">{!! \App\Formulare\Emailschutz::html(\App\Kommunikation\Textsatz::seite($text)) !!}</div>
    </section>
</x-dynamic-component>

{{-- Fußzeile aller Seiten ohne Verwaltung (15.4): Impressum und Datenschutzhinweise des Vereins, dazu öffentliche Regelwerke.
     Ein Link fehlt nur, solange der Verein den Text in der Einrichtung noch nicht eingetragen hat. --}}
@php($werte = app(\App\Vereinsparameter\Vereinsparameter::class))
@php($heute = now()->toDateString())
{{-- Im Portal die Fassung unter dem Portalhost, damit die Fußzeile nicht auf den Host der Verwaltung führt (27.11.2026) --}}
@php($bereich = \App\View\Components\FehlerRahmen::bereich() === 'portal' ? 'portal' : 'formulare')
<footer class="border-t border-zinc-200 bg-white">
    <nav aria-label="Pflichtangaben" class="mx-auto flex max-w-3xl flex-wrap gap-4 px-4 py-3 text-sm">
        @if (filled($werte->wert('verein.impressum', $heute)))
            <a href="{{ route($bereich.'.impressum') }}" class="underline">Impressum</a>
        @endif
        @if (filled($werte->wert('verein.datenschutzhinweise', $heute)))
            <a href="{{ route($bereich.'.datenschutz') }}" class="underline">Datenschutzhinweise</a>
        @endif
        @if (\Illuminate\Support\Facades\DB::table('regelwerk')->where('oeffentlich', true)->exists())
            <a href="{{ route($bereich === 'portal' ? 'portal.satzung' : 'formulare.regelwerke') }}" class="underline">Satzung und Ordnungen</a>
        @endif
    </nav>
</footer>

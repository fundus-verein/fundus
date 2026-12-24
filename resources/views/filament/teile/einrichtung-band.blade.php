{{-- Band über allen Seiten, solange der Verein in Einrichtung ist (E-38), mit dem nächsten Schritt bis zur Abnahme. --}}
@php
    use App\Einrichtung\Abnahmeschritt;
    use App\Filament\Seiten\Verwaltung\Abnahme;
    $link = Abnahme::canAccess() ? Abnahme::getUrl() : null;
    // Ohne Prüfung des Stands (das kostet auf jeder Seite); die Abnahme-Seite sagt, ob die Vorlage noch gilt
    $schritt = app(Abnahmeschritt::class)->naechster();
@endphp
<div style="padding: .3rem .75rem; background: #fef3c7; color: #78350f; border-bottom: 1px solid #f59e0b; font-size: .85em;">
    <strong>In Einrichtung</strong> (Schritt {{ $schritt['schritt'] ?? 1 }} von 3):
    {{ $schritt['text'] ?? '' }}
    @if ($link)
        <a href="{{ $link }}" style="text-decoration: underline; white-space: nowrap;">Zur Abnahme</a>
    @endif
</div>

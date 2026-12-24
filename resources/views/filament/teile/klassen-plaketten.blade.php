{{-- Spalte „Klassen“ der Ablage (18.12.2026, Entscheidung „Mehrere Klassen je Dokument“): Hauptklasse kräftig,
     weitere Klassen hell, Ordnungsklassen (reine Schlagworte ohne Recht und Frist) mit # davor --}}
@php
    /** @var string|null $haupt */
    /** @var list<array{schluessel: string, bezeichnung: string, ordnung: bool}> $weitere */
    $stil = 'font-size:.7rem;line-height:1.1;padding:.15rem .4rem;border-radius:.3rem;white-space:nowrap;';
@endphp
<span class="fundus-klassen" style="display:inline-flex;flex-wrap:wrap;gap:.25rem;max-width:16rem">
    @if ($haupt !== null)
        <span style="{{ $stil }}background:var(--color-primary-100, #dbeafe);color:var(--color-primary-800, #1e40af)" title="Hauptklasse">{{ $haupt }}</span>
    @endif
    @foreach ($weitere as $klasse)
        <span style="{{ $stil }}background:var(--color-gray-100, #f3f4f6);color:var(--color-gray-700, #374151)"
              title="{{ $klasse['ordnung'] ? 'Ordnungsklasse (Schlagwort)' : 'weitere Klasse' }}">{{ $klasse['ordnung'] ? '#' : '' }}{{ $klasse['bezeichnung'] }}</span>
    @endforeach
</span>

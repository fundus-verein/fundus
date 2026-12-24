{{-- Wie weit eine Seite gelesen ist: Bild, Text, Klasse (26.11.2026) --}}
@php
    /** @var array<string, mixed> $record */
    $record = $getRecord();
    $stufe = match ($record['lesestand'] ?? 'fertig') {
        'wartet' => 0,
        'bild' => 1,
        'text' => 2,
        default => 3,
    };
    $text = match ($stufe) {
        0 => 'wartet aufs Lesen',
        1 => 'Bild fertig, Text wird gelesen',
        2 => 'Text gelesen, Klasse folgt',
        default => 'gelesen',
    };
@endphp
@if ($stufe < 3)
    <div role="progressbar" aria-valuemin="0" aria-valuemax="3" aria-valuenow="{{ $stufe }}" aria-label="Seite {{ $record['seite'] }}: {{ $text }}"
         style="display:flex;flex-direction:column;gap:.15rem;width:100%">
        <div style="display:flex;gap:.2rem">
            @foreach (['Bild', 'Text', 'Klasse'] as $i => $schritt)
                <span title="{{ $schritt }}" style="flex:1;height:.3rem;border-radius:.15rem;background:{{ $i < $stufe ? 'var(--color-primary-500, #14b8a6)' : ($i === $stufe && $record['liest'] ? 'var(--color-primary-200, #99f6e4)' : 'rgb(0 0 0 / .1)') }}"></span>
            @endforeach
        </div>
        <span style="font-size:.7rem;color:var(--color-gray-500, #6b7280)">{{ $text }}</span>
    </div>
@endif

{{-- Spalte „KI“ der Dokumentliste (Fachkonzept 11.9, 23.11.2026): Zustand, geschätzter Balken, Abzeichen --}}
@php
    /** @var \App\Dokumente\Eingang\KiStatus $ki */
    $farbe = match ($ki->zustand) {
        \App\Dokumente\Eingang\KiStatus::FEHLER => 'var(--color-danger-600, #dc2626)',
        \App\Dokumente\Eingang\KiStatus::LAEUFT, \App\Dokumente\Eingang\KiStatus::WARTET => 'var(--color-primary-600, #2563eb)',
        default => 'var(--color-gray-500, #6b7280)',
    };
@endphp
<span class="fundus-ki" style="display:inline-flex;align-items:center;gap:.35rem;white-space:nowrap">
    <span style="color:{{ $farbe }}">{{ $ki->text }}</span>
    @if ($ki->zustand === \App\Dokumente\Eingang\KiStatus::LAEUFT)
        <span role="progressbar" aria-label="{{ $ki->geschaetzt ? 'geschätzter Fortschritt' : 'Fortschritt' }}" @if ($ki->prozent !== null) aria-valuenow="{{ $ki->prozent }}" aria-valuemin="0" aria-valuemax="100" @endif
              style="display:inline-block;width:4rem;height:.4rem;border-radius:9999px;background:var(--color-gray-200, #e5e7eb);overflow:hidden">
            <span style="display:block;height:100%;border-radius:9999px;background:{{ $farbe }};width:{{ $ki->prozent ?? 100 }}%;{{ $ki->prozent === null ? 'opacity:.45' : '' }}"></span>
        </span>
        @if ($ki->stand !== null)
            <span style="font-size:.7rem;color:var(--color-gray-500, #6b7280);font-variant-numeric:tabular-nums">{{ $ki->stand }}</span>
        @endif
    @endif
    @if ($ki->vorschlag)
        <span style="font-size:.7rem;line-height:1;padding:.15rem .35rem;border-radius:.3rem;background:var(--color-success-100, #dcfce7);color:var(--color-success-700, #15803d)">Vorschlag</span>
    @endif
    @if ($ki->neu)
        <span style="font-size:.7rem;line-height:1;padding:.15rem .35rem;border-radius:.3rem;background:var(--color-warning-100, #fef3c7);color:var(--color-warning-700, #b45309)">neu</span>
    @endif
</span>

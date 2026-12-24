{{-- Verpflichtung auf Vertraulichkeit (Fachkonzept 17.7): Text des Vereins, Häkchen, Knopf. Kein Weg an der Seite vorbei,
     solange die geltende Fassung nicht bestätigt ist (Middleware VertraulichkeitBestaetigen). --}}
<x-filament-panels::page>
    @if ($text === null)
        <p>Der Verein hat keine Verpflichtung auf Vertraulichkeit hinterlegt.</p>
    @else
        <section class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" style="padding: .75rem 1rem; max-width: 56rem;">
            <p style="margin: 0 0 .5rem; color: rgb(107 114 128); font-size: .8125rem;">
                Fassung vom {{ $fassung }}@if (! $offen && $zuletzt), von dir bestätigt am {{ $zuletzt }}@endif
            </p>
            <div class="fi-prose prose dark:prose-invert" style="max-width: none; font-size: .9rem;">{!! $text !!}</div>
        </section>
        @if ($offen)
            <form wire:submit="bestaetigen" style="max-width: 56rem; display: flex; flex-direction: column; gap: .75rem;">
                <label style="display: flex; gap: .5rem; align-items: flex-start;">
                    <input type="checkbox" wire:model="gelesen" class="fi-checkbox-input" style="margin-top: .2rem;">
                    <span>Ich habe die Verpflichtung gelesen und halte mich daran, auch nach dem Ende meiner Aufgabe im Verein.</span>
                </label>
                @error('gelesen')<p style="color: rgb(220 38 38); font-size: .8125rem; margin: 0;">{{ $message }}</p>@enderror
                <div><x-filament::button type="submit">Bestätigen und weiter</x-filament::button></div>
            </form>
        @endif
    @endif
</x-filament-panels::page>

{{--
    Hinweis „im Ausgang“ (App\Filament\Ausgangshinweis, 5.12.2026). Leer und verborgen, wenn nichts wartet; der Rahmen
    bleibt, damit wire:poll weiter nachzählt. In der Seitenleiste unter „Person suchen“ (eingeklappt nur Symbol und Zahl), in der
    Titelleiste der App rechts neben der Suche. Gelb wie andere Hinweise auf Offenes; ein Klick öffnet den Ausgang.
--}}
{{-- Leer unsichtbar (display: none), damit die Seitenleiste keinen Abstand für ihn hält (5.12.2026); darum poll ohne
     .visible, das bei verborgenem Element nie zählte. Livewire bremst das Nachzählen in Hintergrund-Reitern selbst. --}}
<div wire:poll.30s class="fu-ausgangshinweis" style="{{ $offen === 0 ? 'display: none;' : ($ort !== 'titel' ? 'padding: 0 .75rem;' : '') }}">
    @if ($offen > 0)
        <a href="{{ $url }}" wire:navigate data-fu-ausgangshinweis
           title="{{ $offen === 1 ? 'Eine Nachricht wartet' : $offen.' Nachrichten warten' }} im Ausgang auf die Freigabe{{ $eigene > 0 ? ', davon '.$eigene.' von dir erstellt' : '' }}"
           style="display: inline-flex; align-items: center; gap: .35rem; padding: .15rem .55rem; border-radius: 9999px; font-size: .8125rem; font-weight: 500;
                  background: var(--warning-50); color: var(--warning-700); border: 1px solid var(--warning-300); app-region: no-drag; -webkit-app-region: no-drag;">
            <x-filament::icon icon="heroicon-o-envelope" style="width: 1rem; height: 1rem;" />
            <span>{{ $offen }}</span>
            <span @if ($ort !== 'titel') x-show="$store.sidebar.isOpen" @endif>im Ausgang</span>
        </a>
    @endif
</div>

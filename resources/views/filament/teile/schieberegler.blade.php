{{--
    Schieberegler für eine Toleranz über einer Liste (30.11.2026): ändert die Livewire-Eigenschaft $modell beim Loslassen,
    die Liste rechnet sich dann neu. Die Zahl daneben folgt dem Regler schon beim Ziehen (Alpine). Hilfe als (i)-Tooltip,
    nicht per Tab anspringbar (UI-Leitbild).
--}}
<div x-data="{ wert: {{ (int) $wert }} }" style="display: flex; align-items: center; gap: .6rem; font-size: .8125rem; flex-wrap: wrap;">
    <label for="regler-{{ $modell }}" style="font-weight: 500;">{{ $titel }}</label>
    <input id="regler-{{ $modell }}" type="range" min="{{ $min }}" max="{{ $max }}" step="{{ $schritt }}" value="{{ (int) $wert }}"
        x-on:input="wert = $event.target.value" x-on:change="$wire.set('{{ $modell }}', parseInt($event.target.value))"
        style="width: 12rem; accent-color: var(--primary-600);">
    <span style="min-width: 3rem; font-variant-numeric: tabular-nums;"><span x-text="wert"></span> %</span>
    @if ((int) $wert !== (int) $vorgabe)
        <button type="button" x-on:click="$wire.set('{{ $modell }}', null)" style="text-decoration: underline; opacity: .75;">Vorgabe {{ $vorgabe }} %</button>
    @endif
    <span x-tooltip="{ content: @js($hilfe), theme: $store.theme }" style="display: inline-flex; opacity: .55; cursor: help;">
        <x-filament::icon :icon="\App\Filament\Erlaeuterung::SYMBOL" style="width: 1rem; height: 1rem;" />
    </span>
</div>

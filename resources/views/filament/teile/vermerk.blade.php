{{--
    Ein Vermerk „Aufgehoben von … am …: Grund“ als (i)-Symbol mit Tooltip (App\Protokoll\Erfassung).
    Erwartet: $text (string oder null; ohne Text erscheint nichts)
--}}
@if (filled($text ?? null))
    <span x-data x-tooltip="{ content: @js($text), theme: $store.theme }" style="display: inline-flex; vertical-align: middle; opacity: .55;">
        <x-filament::icon icon="heroicon-o-information-circle" style="width: 1rem; height: 1rem;" tabindex="-1" />
    </span>
@endif

{{--
    „zuletzt geändert von … am …“ als (i)-Symbol mit Tooltip (Backlog 3, Teil D), aus dem Änderungsprotokoll.
    Erwartet: $eintrag (Protokolleintrag oder null; ohne Eintrag, z. B. im Altbestand, erscheint nichts)
--}}
@if ($eintrag !== null)
    @php
        $wer = $eintrag->benutzer?->name ?? ($eintrag->benutzer_id === null ? 'System' : 'Benutzer '.$eintrag->benutzer_id);
        // Fachlich gedeutet („Anschrift geändert ab …“ statt nur „Angelegt“, 8.12.2026)
        $text = \App\Protokoll\Protokollanzeige::was($eintrag).', von '.$wer.' am '
            .$eintrag->zeitpunkt->timezone(config('app.timezone'))->format('d.m.Y H:i')
            .($eintrag->quelle !== null && $eintrag->quelle !== 'Verwaltung' ? ' ('.$eintrag->quelle.')' : '');
    @endphp
    <span x-data x-tooltip="{ content: @js($text), theme: $store.theme }" style="display: inline-flex; vertical-align: middle; opacity: .55;">
        <x-filament::icon icon="heroicon-o-information-circle" style="width: 1rem; height: 1rem;" tabindex="-1" />
    </span>
@endif

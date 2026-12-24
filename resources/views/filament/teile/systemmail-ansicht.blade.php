{{--
    Systemmail an den Partner (Korrespondenz::systemmail): Text so, wie er hinausging, Anmelde- und Bestätigungslinks
    unkenntlich. Erwartet: $daten (?array{mail, html, text}).
--}}
@if ($daten === null)
    <p>Diese Systemmail gibt es nicht oder sie gehört nicht zu diesem Partner.</p>
@else
    <div style="display: grid; gap: .5rem;">
        <div style="font-size: .8125rem; opacity: .8;">
            An {{ $daten['mail']->an }} · gesendet {{ date('d.m.Y H:i', strtotime($daten['mail']->gesendet_am)) }} · Systemmail, Links mit Schlüssel sind unkenntlich
        </div>
        @include('filament.teile.mail-rahmen', ['html' => $daten['html'], 'text' => $daten['text'], 'hoehe' => 'calc(100vh - 20rem)'])
    </div>
@endif

{{--
    Vorschau einer E-Mail (Vorlagenliste mit Beispielwerten, Aussendungsliste für einen Empfänger):
    die E-Mail im festen Rahmen (in einem abgeschotteten iframe, damit ihr HTML die Seite nicht berührt),
    die Anhänge und der Textteil, der als Alternative mitgeht.
--}}
<div style="display: grid; gap: .75rem;">
    <div style="font-size: .875rem;"><span style="opacity: .7;">Betreff:</span> <strong>{{ $betreff }}</strong></div>
    @if (($anhaenge ?? []) !== [])
        <div style="font-size: .875rem;"><span style="opacity: .7;">Anhänge:</span> {{ implode(' · ', $anhaenge) }}</div>
    @endif
    <iframe sandbox="" srcdoc="{{ $email }}" title="Vorschau der E-Mail"
            style="width: 100%; height: 22rem; border: 1px solid rgba(127,127,127,.3); border-radius: .5rem; background: #fff;"></iframe>
    <details style="font-size: .8125rem;">
        <summary style="cursor: pointer;">Textteil der E-Mail</summary>
        <pre style="white-space: pre-wrap; margin-top: .5rem;">{{ $text }}</pre>
    </details>
</div>

{{--
    Mailtext im festen Rahmen (ZeigtKorrespondenz): HTML nur im iframe mit leerem sandbox (keine Skripte,
    keine Formulare, keine Popups) und eigener CSP (Mailansicht::rahmen), daneben der Umschalter auf reinen
    Text (21.11.2026). Der Rahmen hat eine eigene Bildlaufleiste, der Dialog bleibt fest.
    Erwartet: $html (?string, vollständiges Dokument), $text (string), $hoehe (CSS), optional $hinweis (?string).
--}}
<div x-data="{ art: @js($html !== null ? 'html' : 'text') }" style="display: grid; gap: .25rem;">
    @if ($html !== null || ($hinweis ?? null) !== null)
        <div style="display: flex; gap: .5rem; align-items: center; font-size: .75rem;">
            @if ($html !== null)
                <button type="button" x-on:click="art = 'html'" :style="art === 'html' ? 'font-weight: 600; text-decoration: underline;' : 'opacity: .7;'">Formatiert</button>
                <button type="button" x-on:click="art = 'text'" :style="art === 'text' ? 'font-weight: 600; text-decoration: underline;' : 'opacity: .7;'">Text</button>
            @endif
            @if (($hinweis ?? null) !== null)
                <span style="opacity: .7; margin-left: auto;">{{ $hinweis }}</span>
            @endif
        </div>
    @endif
    @if ($html !== null)
        <iframe x-show="art === 'html'" sandbox="" srcdoc="{{ $html }}" title="Inhalt der E-Mail"
                style="width: 100%; height: {{ $hoehe }}; border: 1px solid rgba(127,127,127,.3); border-radius: .5rem; background: #fff;"></iframe>
    @endif
    <pre x-show="art === 'text'"
         style="{{ $html !== null ? 'display: none; ' : '' }}white-space: pre-wrap; overflow-wrap: anywhere; margin: 0; padding: .5rem .75rem; font-family: inherit; height: {{ $hoehe }}; overflow: auto; font-size: .8125rem; border: 1px solid rgba(127,127,127,.3); border-radius: .5rem;">{{ $text !== '' ? $text : '(kein Text)' }}</pre>
</div>

{{--
    Legende der Platzhalter neben einem Textfeld (Vorlagen-Editor, Mail und Brief an eine Person):
    Name und ein Beispielwert, wie er in der Vorschau erscheint („hier: …“); die Bedeutung steht hinter dem (i)
    (24.11.2026: Legende knapp halten, Erläuterung als Tooltip). Ein Klick auf den Namen fügt
    ihn an der Schreibmarke ein, im zuletzt bearbeiteten Feld (Betreff oder Text), sonst im Textfeld.
    Die Knöpfe sind nicht per Tab erreichbar, damit Tab im Formular von Feld zu Feld springt (20.11.2026).
--}}
<div class="fu-legende" style="font-size: .75rem; line-height: 1.3;"
     x-data="{
        bed: @js(array_key_exists('brief', $platzhalter) ? 'brief' : (array_key_first($platzhalter) ?? '')),
        bedingung(sonst) {
            const m = (t) => '{' + '{' + t + '}' + '}';
            this.einfuegen({ vor: m('#wenn ' + this.bed), nach: (sonst ? m('#sonst') + '…' : '') + m('/wenn') });
        },
        // t: Text an der Schreibmarke, oder { vor, nach } um die Markierung (ohne Markierung steht „…“ dazwischen)
        einfuegen(t) {
            const box = $el.closest('.fi-modal-window') ?? document;
            const editor = box.querySelector('[data-markdownfeld] .md-flaeche');
            if (editor && editor.offsetParent !== null && (editor.contains(document.activeElement) || ! (document.activeElement?.tagName === 'INPUT' && box.contains(document.activeElement)))) {
                editor.closest('[data-markdownfeld]').dispatchEvent(new CustomEvent('md-einfuegen', { detail: t }));
                return;
            }
            let f = document.activeElement;
            const passt = (e) => e && box.contains(e) && (e.tagName === 'TEXTAREA' || (e.tagName === 'INPUT' && e.type === 'text'));
            if (! passt(f)) { f = box.querySelector('textarea'); }
            if (! f) { return; }
            const a = f.selectionStart ?? f.value.length, b = f.selectionEnd ?? a;
            f.setRangeText(typeof t === 'string' ? t : t.vor + (f.value.slice(a, b) || '…') + t.nach, a, b, 'end');
            f.dispatchEvent(new Event('input', { bubbles: true }));
            f.focus();
        },
     }">
    <div style="font-weight: 600; margin-bottom: .25rem;">Bedingung
        <span x-data x-tooltip="{ content: 'Der Text dazwischen erscheint nur, wenn der gewählte Wert nicht leer ist, sonst der nach „sonst“. Ist Text markiert, wird er eingeschlossen.', theme: $store.theme }"
              style="display: inline-flex; vertical-align: middle; opacity: .55; cursor: help;"><x-filament::icon icon="heroicon-o-information-circle" style="width: .9rem; height: .9rem;" /></span>
    </div>
    <div class="legende-bedingung">
        <span>wenn</span>
        <select x-model="bed" tabindex="-1" aria-label="Wert der Bedingung">
            @foreach (['ja' => array_filter($platzhalter, fn (array $p): bool => str_contains($p['erklaerung'], 'für {'.'{#wenn')), 'alle' => $platzhalter] as $gruppe => $liste)
                @if ($liste !== [])
                    <optgroup label="{{ $gruppe === 'ja' ? 'Ja/Nein-Werte' : 'Alle Werte' }}">
                        @foreach ($liste as $name => $p)
                            @if ($gruppe === 'ja' || ! str_contains($p['erklaerung'], 'für {'.'{#wenn'))
                                <option value="{{ $name }}" @selected($name === 'brief')>{{ $name }}</option>
                            @endif
                        @endforeach
                    </optgroup>
                @endif
            @endforeach
        </select>
        <button type="button" tabindex="-1" title="Markierten Text einschließen oder an der Schreibmarke einfügen" x-on:mousedown.prevent x-on:click="bedingung(false)">einfügen</button>
        <button type="button" tabindex="-1" title="Mit einem zweiten Teil für den anderen Fall" x-on:mousedown.prevent x-on:click="bedingung(true)">mit „sonst“</button>
    </div>
    <div style="font-weight: 600; margin-bottom: .25rem;">Platzhalter <span style="font-weight: 400; opacity: .6;">(Klick fügt ein)</span></div>
    <table style="width: 100%; border-collapse: collapse;">
        @foreach ($platzhalter as $name => $p)
            @php($marke = '{'.'{'.$name.'}'.'}')
            <tr style="border-top: 1px solid rgba(127,127,127,.2); vertical-align: top;">
                <td style="padding: .2rem .4rem .2rem 0; white-space: nowrap;">
                    <button type="button" tabindex="-1" title="An der Schreibmarke einfügen"
                            x-on:mousedown.prevent x-on:click="einfuegen(@js($marke))"
                            style="cursor: pointer; background: none; border: 0; padding: 0; color: inherit;"><code>{{ $marke }}</code></button>
                </td>
                <td style="padding: .2rem 0;">
                    @if ($p['beispiel'] !== '')
                        <span style="opacity: .7;">{{ $beispielLabel ?? 'hier:' }} {{ \Illuminate\Support\Str::limit($p['beispiel'], 60) }}</span>
                    @endif
                    <span x-data x-tooltip="{ content: @js($p['erklaerung']), theme: $store.theme }"
                          style="display: inline-flex; vertical-align: middle; opacity: .55; cursor: help;">
                        <x-filament::icon icon="heroicon-o-information-circle" style="width: .9rem; height: .9rem;" />
                    </span>
                </td>
            </tr>
        @endforeach
    </table>
    @if ($zweck === '' && ! ($nurAllgemeine ?? false))
        <div style="opacity: .6; margin-top: .25rem;">Weitere Platzhalter je nach Zweck erscheinen, sobald ein Zweck gewählt ist.</div>
    @endif
</div>

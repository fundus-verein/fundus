{{--
    Eine Mail aus dem Vereinspostfach (ZeigtKorrespondenz::eingangsmailAnsehenAction, Fachkonzept 11.6),
    frisch aus der .eml gelesen: Kopf, Zustellbericht bei Rückläufern, Anhänge, Text und HTML.
--}}
@if ($daten === null)
    <p style="opacity: .7;">Die E-Mail gibt es nicht oder du darfst sie nicht sehen.</p>
@else
    @php
        $inhalt = $daten['inhalt'];
        $nachricht = $daten['nachricht'];
        // Rückläufer mit eingebetteter Originalmail: oben der Bericht, darunter das Original statt des kurzen Servertexts
        $hoehe = $inhalt->original !== null || $inhalt->bericht !== [] ? 'calc(100vh - 30rem)' : 'calc(100vh - 24rem)';
    @endphp
    <div style="display: grid; gap: .5rem; font-size: .8125rem;">
        @include('filament.teile.mail-kopf', ['inhalt' => $inhalt, 'id' => $id, 'abgelegt' => $daten['abgelegt'] ?? []])
        @if ($inhalt->bericht !== [])
            <div style="border: 1px solid rgb(220 38 38 / .4); border-radius: .5rem; padding: .25rem .5rem;">
                <div style="font-weight: 600;">Zustellbericht des Mail-Servers</div>
                @foreach ($inhalt->bericht as $b)
                    <div><strong>{{ $b['empfaenger'] }}</strong>: {{ $b['ergebnis'] }}@if ($b['status']) <span style="opacity: .7;">(Status {{ $b['status'] }})</span>@endif @if ($b['grund'])· {{ $b['grund'] }}@endif</div>
                @endforeach
                @if ($nachricht !== null)
                    <div style="opacity: .7;">Betrifft die Nachricht „{{ $nachricht->betreff }}“ an {{ $nachricht->ziel }} vom {{ date('d.m.Y', strtotime($nachricht->erzeugt_am)) }}.</div>
                @endif
            </div>
        @endif
        @if ($inhalt->original !== null)
            <div x-data="{ teil: 'original' }" style="display: grid; gap: .25rem;">
                <div style="display: flex; gap: .5rem; font-size: .75rem;">
                    <button type="button" x-on:click="teil = 'original'" :style="teil === 'original' ? 'font-weight: 600; text-decoration: underline;' : 'opacity: .7;'">Ursprüngliche Mail</button>
                    <button type="button" x-on:click="teil = 'hinweis'" :style="teil === 'hinweis' ? 'font-weight: 600; text-decoration: underline;' : 'opacity: .7;'">Text des Mail-Servers</button>
                </div>
                <div x-show="teil === 'original'" style="display: grid; gap: .25rem; padding-left: .5rem; border-left: 3px solid rgba(127,127,127,.3);">
                    @include('filament.teile.mail-kopf', ['inhalt' => $inhalt->original, 'id' => $id, 'abgelegt' => []])
                    @include('filament.teile.mail-rahmen', ['html' => $inhalt->original->html, 'text' => $inhalt->original->text, 'hoehe' => $hoehe,
                        'hinweis' => $inhalt->original->externeBilder ? 'Bilder von fremden Servern werden nicht geladen.' : null])
                </div>
                <div x-show="teil === 'hinweis'" style="display: none;">
                    @include('filament.teile.mail-rahmen', ['html' => $inhalt->html, 'text' => $inhalt->text, 'hoehe' => $hoehe])
                </div>
            </div>
        @else
            @if ($inhalt->originalkopf !== null)
                <details>
                    <summary style="cursor: pointer;">Kopfzeilen der ursprünglichen Mail</summary>
                    <pre style="white-space: pre-wrap; overflow-wrap: anywhere; margin: .25rem 0 0; max-height: 6rem; overflow: auto;">{{ $inhalt->originalkopf }}</pre>
                </details>
            @endif
            @include('filament.teile.mail-rahmen', ['html' => $inhalt->html, 'text' => $inhalt->text, 'hoehe' => $hoehe,
                'hinweis' => $inhalt->externeBilder ? 'Bilder von fremden Servern werden nicht geladen.' : null])
        @endif
    </div>
@endif

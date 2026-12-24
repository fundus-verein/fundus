{{--
    Bereich Berichte › Jahresbericht: links der Text (Markdown wie in Briefvorlagen), rechts der KI-Entwurf,
    darunter die Kennzahlen, die ins PDF kommen. Solange der Entwurf geschrieben wird, fragt die Seite alle
    fünf Sekunden nach.
--}}
<x-filament-panels::page>
    @if ($gewaehlt === null)
        <p style="font-size: .875rem; color: rgb(107 114 128);">Kein Jahr auswählbar.</p>
    @else
        <div @if ($stand?->ki_status === 'angefordert') wire:poll.5s @endif
             class="fundus-kacheln">
            <section class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" style="padding: .5rem .75rem;">
                <label for="jahresbericht-text" style="display: block; font-weight: 600; font-size: .9rem; margin: 0 0 .35rem;">
                    Text des Jahresberichts {{ $gewaehlt }}
                </label>
                <textarea id="jahresbericht-text" wire:model="text" rows="18"
                          class="fi-input block w-full rounded-lg border-none bg-white text-sm ring-1 ring-gray-950/10 dark:bg-white/5 dark:ring-white/20"
                          style="padding: .4rem .6rem; font-family: inherit; resize: vertical;"
                          placeholder="Was war im Jahr los? Überschriften mit ##, Aufzählungen mit -, fett mit **…**."></textarea>
                <p style="margin: .3rem 0 0; font-size: .75rem; color: rgb(107 114 128);">
                    Gespeichert wird mit „Text speichern“. PDF und Ablage nehmen den gespeicherten Text.
                </p>
            </section>

            <section class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" style="padding: .5rem .75rem; font-size: .8125rem;">
                <h3 style="font-weight: 600; font-size: .9rem; margin: 0 0 .35rem;">KI-Entwurf</h3>
                @if ($stand?->ki_status === 'angefordert')
                    <p>Der Entwurf wird geschrieben (angefordert {{ \Illuminate\Support\Carbon::parse($stand->ki_angefordert_am)->timezone(config('app.timezone'))->format('d.m.Y H:i') }}) …</p>
                @elseif ($stand?->ki_status === 'fehler')
                    <p style="color: #b91c1c;">Der Entwurf ist fehlgeschlagen: {{ $stand->ki_meldung }}</p>
                @elseif ($stand?->ki_status === 'fertig')
                    <p style="margin: 0 0 .3rem; color: rgb(107 114 128);">
                        Von {{ $stand->ki_verfahren }} am {{ \Illuminate\Support\Carbon::parse($stand->ki_fertig_am)->timezone(config('app.timezone'))->format('d.m.Y H:i') }}.
                        Bitte prüfen: Das Sprachmodell kennt nur die Kennzahlen unten, Stellen mit [bitte ergänzen] füllt der Vorstand.
                    </p>
                    <div style="white-space: pre-wrap; max-height: 24rem; overflow: auto; padding: .4rem .6rem; border-radius: .4rem; background: color-mix(in srgb, currentColor 5%, transparent);">{{ $stand->ki_entwurf }}</div>
                @else
                    <p style="color: rgb(107 114 128);">
                        @if ($kiGrund)
                            {{ $kiGrund }}
                        @else
                            Noch kein Entwurf. „KI-Entwurf schreiben lassen“ schickt nur die Kennzahlen unten (Summen und Anzahlen, keine Namen) an das Sprachmodell.
                        @endif
                    </p>
                @endif
            </section>
        </div>

        <h2 style="font-weight: 600; font-size: 1rem; margin: .5rem 0 0;">Kennzahlen (kommen ins PDF)</h2>
        @include('filament.seiten.berichte.tabellen', ['bericht' => $kennzahlen])
    @endif
</x-filament-panels::page>

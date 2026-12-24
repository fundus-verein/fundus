{{-- Klasse eines Schriftstücks an seiner ersten Kachel („Eingang bearbeiten“, Fachkonzept 11.7; 26.11.2026):
     Haken = fertig. „Stimmt“ legt das Schriftstück sofort an und ordnet es mit der Klasse ein; es verlässt den Eingang.
     „Falsch“ öffnet das Auswahlfeld, und die gewählte Klasse ordnet genauso direkt ein. Liegt ein Teil nach
     „N Schriftstücke anlegen“ ohne Klasse im Eingang, ordnen Haken und Auswahl dieses Teildokument ein. --}}
@php
    /** @var array<string, mixed> $record */
    $record = $getRecord();
    $seite = (int) $record['seite'];
    $teilDokument = $record['teil_dokument'] ?? null;
    $offen = (bool) ($record['offen'] ?? true);
    $eingeordnet = $teilDokument !== null && $teilDokument['eingeordnet'];
    // Was „Stimmt“ und die Auswahl tun: im Stapel das Schriftstück anlegen und einordnen, sonst das Teildokument einordnen
    $methode = $teilDokument !== null ? 'teilEinordnen' : 'einordnenAnKachel';
    $vorschlag = $record['vorschlag'] ?? null;
    $waehlbar = ! $eingeordnet && ($teilDokument !== null || $offen);
    // Zwei rechteckige Knöpfe, die zusammen die ganze Kachelbreite füllen (26.11.2026); groß genug für den Daumen
    $knopf = 'flex:1 1 0;min-width:0;white-space:nowrap;display:inline-flex;align-items:center;justify-content:center;gap:.3rem;min-height:2.25rem;padding:.25rem .5rem;border-radius:.375rem;border:1px solid;cursor:pointer;font-size:.8125rem;font-weight:600';
    // Schlüssel aus dem Zustand: Ändert er sich beim Nachladen (Vorschlag kommt, eingeordnet), ersetzt Livewire den Block
    // ganz, statt ihn umzubauen. Was sichtbar ist, schaltet eine Klasse an der äußeren Box (fu-aendern)
    $schluessel = 'klasse-'.$seite.'-'.md5((string) json_encode([$vorschlag, $offen, $teilDokument, $record['erste_seite'] ?? false]));
@endphp
@once
    <style>
        .fu-stapel-klasse.fu-aendern .fu-nur-ohne-aendern { display: none !important; }
        .fu-stapel-klasse:not(.fu-aendern) .fu-nur-beim-aendern { display: none; }
    </style>
@endonce
@if ($record['erste_seite'] ?? false)
    {{-- Die Kachel ist kein <button> (nur das Seitenbild öffnet die Großansicht): Knöpfe darin wären verschachtelt.
         „Alle Vorschläge verwerfen“ über den Kacheln öffnet an jeder Kachel die Auswahl (fu-alle-verwerfen). --}}
    <div class="fu-stapel-klasse" wire:key="{{ $schluessel }}" x-data="{ aendern: false }" x-bind:class="{ 'fu-aendern': aendern }"
         @if ($waehlbar) x-on:fu-alle-verwerfen.window="aendern = true" @endif
         style="display:flex;flex-direction:column;gap:.35rem;width:100%">
        @if ($eingeordnet)
            <div style="display:flex;align-items:center;gap:.4rem">
                <span style="color:var(--color-success-600, #16a34a)" aria-hidden="true">✓</span>
                <span style="font-size:.8125rem;font-weight:500">{{ $teilDokument['klasse'] }}</span>
            </div>
            <span style="font-size:.7rem;color:var(--color-gray-500, #6b7280)">eingeordnet, nicht mehr im Eingang</span>
        @elseif (! $waehlbar)
            {{-- Der Scan ist eingeordnet bzw. aufgeteilt: nur anzeigen --}}
            <span style="font-size:.8125rem;font-weight:500">{{ $record['art'] ?? '' }}</span>
        @else
            @if ($vorschlag !== null)
                <div class="fu-nur-ohne-aendern" style="display:flex;flex-direction:column;gap:.1rem">
                    <span style="font-size:.8125rem;font-weight:500">{{ $record['vorschlag_text'] }}</span>
                    <span style="font-size:.7rem;color:var(--color-gray-500, #6b7280)">Vorschlag{{ ($record['vorschlag_quelle'] ?? null) !== null ? ': '.$record['vorschlag_quelle'] : '' }}</span>
                </div>
                @if ($darf)
                    <div class="fu-nur-ohne-aendern" style="display:flex;gap:.5rem;width:100%">
                        <button type="button" title="Stimmt: als {{ $record['vorschlag_text'] }} einordnen" aria-label="Vorschlag {{ $record['vorschlag_text'] }} stimmt, einordnen"
                                wire:click="{{ $methode }}({{ $seite }}, @js($vorschlag))" wire:loading.attr="disabled"
                                style="{{ $knopf }};border-color:var(--color-success-500, #22c55e);background:var(--color-success-50, #f0fdf4);color:var(--color-success-700, #15803d)"><span aria-hidden="true">✓</span> Stimmt</button>
                        <button type="button" title="Falsch: andere Klasse wählen" aria-label="Vorschlag {{ $record['vorschlag_text'] }} ist falsch, andere Klasse wählen"
                                x-on:click="aendern = true"
                                style="{{ $knopf }};border-color:var(--color-danger-500, #ef4444);background:var(--color-danger-50, #fef2f2);color:var(--color-danger-700, #b91c1c)"><span aria-hidden="true">✗</span> Falsch</button>
                    </div>
                @endif
            @endif
            {{-- Auswahlfeld: sofort, wenn es keinen Vorschlag gibt; sonst erst nach „Falsch“. Die Wahl ordnet direkt ein --}}
            <div @class(['fu-nur-beim-aendern' => $vorschlag !== null])>
                <label for="klasse-{{ $seite }}" class="sr-only">Klasse von Schriftstück {{ $record['teil'] }}</label>
                <select id="klasse-{{ $seite }}" @disabled(! $darf)
                        x-on:change="if ($event.target.value !== '') { $wire.{{ $methode }}({{ $seite }}, $event.target.value) }"
                        style="width:100%;font-size:.8125rem;padding:.2rem .4rem;border:1px solid rgb(0 0 0 / .15);border-radius:.375rem;background:#fff;color:#111827">
                    <option value="">– Klasse wählen und einordnen –</option>
                    @foreach ($arten as $schluessel => $bezeichnung)
                        @continue($schluessel === $vorschlag)
                        <option value="{{ $schluessel }}">{{ $bezeichnung }}</option>
                    @endforeach
                </select>
            </div>
        @endif
    </div>
@endif

{{-- Kasten „KI-Dienst“ im Reiter Post & Dokumente der Einrichtung (Fachkonzept 11.9, E-42; 23.11.2026):
     welche KI liest, und warum. Kompakt, zwei Spalten, ohne Scrollen. --}}
@php
    $zeit = fn (?string $iso) => $iso ? \Illuminate\Support\Carbon::parse($iso)->timezone(config('app.timezone'))->format('d.m.Y H:i') : '–';
    $ok = 'color: var(--success-700, #15803d);';
    $nein = 'color: var(--danger-600, #dc2626);';
    $grau = 'color: var(--gray-500, #6b7280);';
@endphp
<x-filament::section compact heading="KI-Dienst für Dokumente: Stand" icon="heroicon-o-cpu-chip" style="margin-bottom: 0.5rem;">
    <div style="display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr); gap: 0.25rem 1.5rem; font-size: 0.875rem; line-height: 1.4;">
        <div>
            <div style="font-weight: 600; margin-bottom: 0.15rem;">
                Gewählt: <span style="{{ $stand['mistral'] ? $ok : '' }}">{{ $stand['gewaehlt'] }}</span>
            </div>
            <ul style="list-style: none; padding: 0; margin: 0;">
                @foreach ($stand['bedingungen'] as $b)
                    <li>
                        <span style="{{ $b['erfuellt'] ? $ok : $nein }}" aria-label="{{ $b['erfuellt'] ? 'erfüllt' : 'nicht erfüllt' }}">{{ $b['erfuellt'] ? '✓' : '✗' }}</span>
                        {{ $b['text'] }}
                        @unless ($b['erfuellt'])
                            <div style="{{ $grau }} margin-left: 1rem;">{{ $b['abhilfe'] }}</div>
                        @endunless
                    </li>
                @endforeach
            </ul>
        </div>
        <dl style="display: grid; grid-template-columns: auto 1fr; gap: 0.1rem 0.75rem; margin: 0;">
            <dt style="{{ $grau }}">Schlüssel</dt><dd style="margin: 0;">{{ $stand['schluessel'] }}</dd>
            <dt style="{{ $grau }}">Modell</dt><dd style="margin: 0;">{{ \Illuminate\Support\Str::after($stand['modell'], 'mistral:') }} <span style="{{ $grau }}">(liest Bilder; OCR {{ $stand['ocr_modell'] }} nur im Rückfall)</span></dd>
            <dt style="{{ $grau }}">Rückfall lokal</dt>
            <dd style="margin: 0;">{{ $stand['rueckfall_moeglich'] ? 'möglich (KI_URL '.$stand['ki_url'].')' : 'aus (KI_URL leer)' }}</dd>
            <dt style="{{ $grau }}">Hintergrund</dt>
            <dd style="margin: 0;">
                @if ($stand['hintergrund'] === null)
                    hat sich noch nicht gemeldet
                @else
                    <span style="{{ $stand['hintergrund']['mistral'] === $stand['mistral'] ? '' : $nein }}">
                        {{ $stand['hintergrund']['mistral'] ? 'liest mit Mistral' : 'liest lokal' }}{{ $stand['hintergrund']['schluessel'] ? '' : ', ohne Schlüssel' }}
                    </span>
                    <span style="{{ $grau }}">({{ $zeit($stand['hintergrund']['zeit']) }})</span>
                @endif
            </dd>
            <dt style="{{ $grau }}">Aufrufe {{ now()->locale('de')->isoFormat('MMMM') }}</dt>
            <dd style="margin: 0;">{{ $stand['zaehler']['aufrufe'] }} an Mistral, {{ $stand['zaehler']['seiten'] }} Seiten</dd>
            <dt style="{{ $grau }}">Lernende Erkennung</dt>
            <dd style="margin: 0;">
                @if ($stand['lernen'] === null)
                    ausgeschaltet
                @else
                    {{ $stand['lernen']['bereit'] ? 'schlägt Klassen vor' : 'lernt noch' }}:
                    {{ $stand['lernen']['seiten'] }} Beispielseiten in {{ $stand['lernen']['klassen'] }} Klassen, Schlagwörter für {{ $stand['lernen']['schlagwortklassen'] }} Klassen
                    @if ($stand['lernen']['vorschlaege'] > 0)
                        <span style="{{ $grau }}">({{ $stand['lernen']['richtig'] }} von {{ $stand['lernen']['vorschlaege'] }} Vorschlägen richtig)</span>
                    @endif
                @endif
            </dd>
            <dt style="{{ $grau }}">Zuletzt gelesen</dt><dd style="margin: 0;">{{ $stand['zuletzt_gelesen'] ?? '–' }}</dd>
            @if ($stand['letzter_test'] !== null)
                <dt style="{{ $grau }}">Letzter Test</dt>
                <dd style="margin: 0; {{ $stand['letzter_test']['ok'] ? '' : $nein }}">{{ $zeit($stand['letzter_test']['zeit']) }}: {{ $stand['letzter_test']['meldung'] }}</dd>
            @endif
            @if ($stand['letzter_rueckfall'] !== null)
                <dt style="{{ $grau }}">Letzter Rückfall</dt>
                <dd style="margin: 0; {{ $nein }}">{{ $zeit($stand['letzter_rueckfall']['zeit']) }}: {{ $stand['letzter_rueckfall']['dienst'] }}. {{ $stand['letzter_rueckfall']['meldung'] }}</dd>
            @endif
        </dl>
    </div>
</x-filament::section>

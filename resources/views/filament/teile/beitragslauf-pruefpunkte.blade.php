{{-- Kopf des Prüfschritts im Beitragslauf (Fachkonzept 7.4): alle Prüfpunkte mit Ergebnis, Problemarten zum Anklicken --}}
@if ($ausgefuehrt)
    Für dieses Beitragsjahr ist der Lauf schon ausgeführt.
@else
    <ul style="margin:0;columns:2;column-gap:2rem">
        @foreach ($punkte as $p)
            @php
                [$zeichen, $farbe] = match ($p['stufe']) {
                    'ok' => ['✓', 'rgb(22 163 74)'],
                    'hinweis' => ['ℹ', 'rgb(37 99 235)'],
                    'sperre' => ['⛔', 'rgb(220 38 38)'],
                    default => ['✗', 'rgb(220 38 38)'],
                };
                $gewaehlt = $problem === $p['schluessel'];
            @endphp
            <li><span style="color:{{ $farbe }};display:inline-block;width:1.2rem">{{ $zeichen }}</span>@if ($p['stufe'] === 'problem')<button type="button" wire:click="$set('problem', {{ $gewaehlt ? 'null' : "'".$p['schluessel']."'" }})" style="{{ $gewaehlt ? 'font-weight:600;text-decoration:underline;' : 'text-decoration:underline dotted;' }}">{{ $p['bezeichnung'] }}: {{ $p['text'] }}</button>@elseif ($p['schluessel'] === 'klaerungen' && $p['stufe'] === 'hinweis'){{ $p['bezeichnung'] }}: {{ $p['text'] }} (<a href="{{ $klaerungen }}" target="_blank" style="text-decoration:underline">ansehen</a>)@else{{ $p['bezeichnung'] }}: {{ $p['text'] }}@endif</li>
        @endforeach
    </ul>
    <div style="margin-top:.4rem">Beheben öffnet den passenden Dialog in einem neuen Tab. Danach hier „Neu prüfen“.</div>
@endif

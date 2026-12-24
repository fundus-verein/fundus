{{-- Kasten „Adressverzeichnis“ in der Einrichtung, Thema Mitglieder & Portal (Fachkonzept 18.7, E-55; 30.11.2026):
     eingeschaltet, eingerichtet, Ladelauf und Datenstand auf einen Blick. Kompakt, zwei Spalten, ohne Scrollen. --}}
@php
    $zeit = fn (?string $iso) => \App\Adressen\Adressverzeichnisstand::zeit($iso);
    $datum = fn (?string $d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d.m.Y') : 'unbekannt';
    $zahl = fn (int $n) => number_format($n, 0, ',', '.');
    $ok = 'color: var(--success-700, #15803d);';
    $nein = 'color: var(--danger-600, #dc2626);';
    $grau = 'color: var(--gray-500, #6b7280);';
    $bedingungen = [
        ['Vereinsparameter „Adressprüfung“ ist eingeschaltet', $stand['eingeschaltet'], 'Unten in der Gruppe „Adressprüfung“ einschalten.'],
        ['Quelle des Kartenauszugs ist eingerichtet', $stand['eingerichtet'], 'In der .env steht ADRESSVERZEICHNIS_QUELLE leer: die Zeile löschen (dann gilt der deutsche Auszug) oder eine Adresse eintragen, dann docker compose up -d (Installationsanleitung, Abschnitt 6).'],
        ['Verzeichnis ist geladen', $stand['geladen'], ! $stand['eingerichtet'] ? 'Erst nach der Quelle.' : ($stand['eingeschaltet'] ? 'Der Hintergrund lädt es heute Nacht ('.\App\Adressen\Adressverzeichnisstand::LADEZEIT.' Uhr).' : 'Der Hintergrund lädt es in der Nacht, nachdem die Adressprüfung eingeschaltet ist.')],
    ];
@endphp
<x-filament::section compact heading="Adressverzeichnis: Stand" icon="heroicon-o-map" style="margin-bottom: 0.5rem;">
    <div style="display: grid; grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr); gap: 0.25rem 1.5rem; font-size: 0.875rem; line-height: 1.4;">
        <div>
            <div style="font-weight: 600; margin-bottom: 0.15rem;">
                Adressprüfung: <span style="{{ $stand['bereit'] ? $ok : $nein }}">{{ $stand['bereit'] ? 'bereit' : 'nicht bereit' }}</span>
            </div>
            <ul style="list-style: none; padding: 0; margin: 0;">
                @foreach ($bedingungen as [$text, $erfuellt, $abhilfe])
                    <li>
                        <span style="{{ $erfuellt ? $ok : $nein }}" aria-label="{{ $erfuellt ? 'erfüllt' : 'nicht erfüllt' }}">{{ $erfuellt ? '✓' : '✗' }}</span>
                        {{ $text }}
                        @unless ($erfuellt)
                            <div style="{{ $grau }} margin-left: 1rem;">{{ $abhilfe }}</div>
                        @endunless
                    </li>
                @endforeach
            </ul>
        </div>
        <dl style="display: grid; grid-template-columns: auto 1fr; gap: 0.1rem 0.75rem; margin: 0;">
            <dt style="{{ $grau }}">Datenstand</dt>
            <dd style="margin: 0;">{{ $stand['geladen'] ? 'Karte vom '.$datum($stand['stand']) : '–' }}</dd>
            <dt style="{{ $grau }}">Umfang</dt>
            <dd style="margin: 0;">{{ $stand['geladen'] ? $zahl($stand['strassen']).' Straßen, '.$zahl($stand['hausnummern']).' Hausnummern' : '–' }}</dd>
            <dt style="{{ $grau }}">Geladen am</dt><dd style="margin: 0;">{{ $stand['geladen'] ? $zeit($stand['geladen_am']) : '–' }}</dd>
            <dt style="{{ $grau }}">Ladelauf</dt>
            <dd style="margin: 0; {{ $stand['haengt'] ? $nein : '' }}">
                @if ($stand['laeuft'])
                    {{ $stand['haengt'] ? 'hängt seit '.$zeit($stand['lauf_seit']).' (Hintergrund neu gestartet?)' : 'läuft seit '.$zeit($stand['lauf_seit']).', '.$zahl($stand['lauf_zeilen']).' Zeilen gelesen' }}
                @elseif ($stand['naechster_lauf'] !== null)
                    nächster am {{ $zeit($stand['naechster_lauf']) }}
                @else
                    keiner geplant
                @endif
            </dd>
            @if ($stand['fehler'] !== null)
                <dt style="{{ $grau }}">Letzter Fehler</dt>
                <dd style="margin: 0; {{ $nein }}">{{ $zeit($stand['fehler_am']) }}: {{ $stand['fehler'] }}</dd>
            @endif
            @if ($stand['quelle'] !== null)
                <dt style="{{ $grau }}">Quelle</dt><dd style="margin: 0; overflow-wrap: anywhere;">{{ $stand['quelle'] }}</dd>
            @endif
        </dl>
    </div>
    <p style="{{ $grau }} font-size: 0.75rem; margin: 0.3rem 0 0;">{{ \App\Adressen\Adressverzeichnis::QUELLE }}, Lizenz ODbL. Ohne Koordinaten, nicht in der Datensicherung.</p>
</x-filament::section>

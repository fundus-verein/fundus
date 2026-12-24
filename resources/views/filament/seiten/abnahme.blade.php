{{--
    Abnahme der Einrichtung (Fachkonzept 5.12, E-38), siehe App\Filament\Seiten\Verwaltung\Abnahme.
    Kompakt wie eine Excel-Übersicht: dichte Tabellen, nichts von fremden Servern.
--}}
@php
    use App\Partner\Darstellung;
    $titel = 'font-weight: 700; margin: .9rem 0 .25rem;';
    $art = ['einrichtung_begonnen' => 'Einrichtung begonnen', 'zur_abnahme_vorgelegt' => 'Zur Abnahme vorgelegt', 'abnahme_abgelehnt' => 'Abnahme abgelehnt', 'abgenommen' => 'Abgenommen', 'zurueckgesetzt' => 'Zurückgesetzt'];
    $symbol = ['erledigt' => '✔ erledigt', 'offen' => '✖ offen', 'pruefen' => '⚠ prüfen'];
    $farbe = ['erledigt' => '#15803d', 'offen' => '#b91c1c', 'pruefen' => '#b45309'];
@endphp

<x-filament-panels::page>
    {{-- Schrittleiste und „Nächster Schritt“: wer jetzt was tun muss (19.11.2026), Baukasten „Ablauf“ --}}
    @if ($ablauf)
        {{ $ablauf->ansicht() }}
    @endif

    {{-- Status --}}
    <div style="padding: .5rem .75rem; border-radius: .4rem; border: 1px solid color-mix(in srgb, currentColor 25%, transparent);">
        @if ($inEinrichtung)
            <strong>Der Verein ist in Einrichtung.</strong>
            Zweitfreigaben ruhen, der Administrator richtet allein ein; das Änderungsprotokoll ist noch nicht festgeschrieben.
            @if ($vorlage)
                Zur Abnahme vorgelegt von {{ $vorlage->durch_name }} am {{ Darstellung::datum(substr($vorlage->zeitpunkt, 0, 10)) }}
                @if ($aktuell) (der Stand unten entspricht der Vorlage). @else — <strong style="color: #b91c1c;">der Stand hat sich seit der Vorlage geändert; bitte neu vorlegen.</strong> @endif
            @else
                Noch nichts zur Abnahme vorgelegt.
            @endif
        @elseif ($abgenommen)
            <strong>Abgenommen</strong> von {{ $abgenommen->durch_name }} am {{ Darstellung::datum(substr($abgenommen->zeitpunkt, 0, 10)) }}.
            Grundlage: {{ $abgenommen->grundlage }}.
            Es gilt der Normalbetrieb mit den eingestellten Freigaben. Unten steht der Stand, der abgenommen wurde.
        @else
            <strong>Der Verein ist im Normalbetrieb.</strong> Diese Installation wurde nicht über die Ersteinrichtung mit Abnahme eingerichtet.
        @endif
    </div>

    @if ($stand)
        <div style="{{ $titel }}">Prüfpunkte</div>
        <table class="fu-tabelle">
            <tbody>
                @foreach ($stand['pruefpunkte'] as $p)
                    <tr>
                        <td style="white-space: nowrap; color: {{ $farbe[$p['status']] ?? 'inherit' }}; font-weight: 600;">{{ $symbol[$p['status']] ?? $p['status'] }}</td>
                        <td>{{ $p['punkt'] }}</td>
                        <td style="opacity: .75;">{{ $p['detail'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div style="{{ $titel }}">Konten und Rollen</div>
        <table class="fu-tabelle">
            <thead><tr>
                <th>Name</th><th>E-Mail</th><th>Rollen</th>
                <th>2. Faktor</th><th>Hinweis</th>
            </tr></thead>
            <tbody>
                @foreach ($stand['konten'] as $k)
                    <tr>
                        <td>{{ $k['name'] }}</td>
                        <td>{{ $k['email'] }}</td>
                        <td>{{ $k['rollen'] ? implode(', ', $k['rollen']) : '–' }}</td>
                        <td>{{ $k['zweiter_faktor'] ? 'ja' : 'nein' }}</td>
                        <td style="color: #b45309;">{{ implode('; ', $k['hinweise']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div style="{{ $titel }}">Freigaben im Normalbetrieb</div>
        <table class="fu-tabelle">
            <tbody>
                @foreach ($stand['freigaben'] as $f)
                    <tr>
                        <td>{{ $f['bezeichnung'] }}</td>
                        <td style="white-space: nowrap;">{{ $f['an'] ? 'Zweitfreigabe an' : 'aus (Nachkontrolle)' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <div style="{{ $titel }}">Vereinsparameter (Pflichtparameter und gesetzte Werte)</div>
        <table class="fu-tabelle">
            <thead><tr>
                <th>Bereich</th><th>Parameter</th><th>Wert</th>
                <th>Herkunft</th><th>Gilt ab</th><th>Grundlage</th>
            </tr></thead>
            <tbody>
                @foreach ($stand['parameter'] as $p)
                    <tr>
                        <td>{{ $p['bereich'] }}</td>
                        <td>{{ $p['bezeichnung'] }}</td>
                        <td>{{ is_scalar($p['wert']) ? (is_bool($p['wert']) ? ($p['wert'] ? 'ja' : 'nein') : $p['wert']) : json_encode($p['wert'], JSON_UNESCAPED_UNICODE) }}</td>
                        <td>{{ $p['herkunft'] }}</td>
                        <td>{{ $p['ab'] ? Darstellung::datum($p['ab']) : '–' }}</td>
                        <td>{{ $p['grundlage'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div style="{{ $titel }}">Verlauf</div>
    <table class="fu-tabelle">
        <tbody>
            @foreach ($verlauf as $v)
                <tr>
                    <td style="white-space: nowrap;">{{ Darstellung::datum(substr($v->zeitpunkt, 0, 10)) }}</td>
                    <td>{{ $art[$v->art] ?? $v->art }}@if ($v->umfang) ({{ $v->umfang === 'alles' ? 'alles' : 'Mitgliederdaten' }})@endif</td>
                    <td>{{ $v->durch_name }}</td>
                    <td style="opacity: .75;">{{ $v->grundlage }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</x-filament-panels::page>

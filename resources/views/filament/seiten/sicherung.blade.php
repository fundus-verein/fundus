{{--
    Verwaltung › Sicherung (App\Filament\Seiten\Verwaltung\Sicherung): Stand oben, darunter die letzten Läufe.
    Kompakt wie eine Excel-Übersicht, nichts von fremden Servern.
--}}
@php
    $farbe = ['ok' => '#15803d', 'veraltet' => '#b45309', 'ueberfaellig' => '#b91c1c', 'fehler' => '#b91c1c', 'fehlt' => '#b91c1c'];
    $zeit = fn (string $t): string => \Illuminate\Support\Carbon::parse($t)->timezone(config('app.timezone'))->format('d.m.Y H:i');
    $mb = fn (?int $b): string => $b === null ? '–' : number_format($b / 1048576, 1, ',', '.').' MB';
    $l = $stand['letzte'];
@endphp

<x-filament-panels::page>
    <div style="padding: .5rem .75rem; border-radius: .4rem; border: 1px solid color-mix(in srgb, {{ $farbe[$stand['status']] }} 60%, transparent);">
        <strong style="color: {{ $farbe[$stand['status']] }};">{{ $stand['status'] === 'ok' ? '✔' : '✖' }} {{ $stand['text'] }}</strong>
        <table style="margin-top: .35rem; font-size: .85rem; border-collapse: collapse; overflow-wrap: anywhere;">
            <tr><td style="padding-right: 1rem; opacity: .75; overflow-wrap: normal;">Letzte erfolgreiche Sicherung</td>
                <td>{{ $l ? $zeit($l->zeitpunkt).' · '.$l->buendel.' · '.$mb($l->groesse === null ? null : (int) $l->groesse) : '–' }}</td></tr>
            <tr><td style="padding-right: 1rem; opacity: .75; overflow-wrap: normal;">Migrationsstand der Sicherung</td>
                <td>{{ $l ? $l->migrationen.' Migrationen, zuletzt '.$l->letzte_migration : '–' }}</td></tr>
            <tr><td style="padding-right: 1rem; opacity: .75; overflow-wrap: normal;">Migrationsstand der Anwendung</td>
                <td>{{ $stand['anwendung_migrationen'] }} Migrationen, zuletzt {{ $stand['anwendung_letzte'] ?? '–' }}</td></tr>
            <tr><td style="padding-right: 1rem; opacity: .75; overflow-wrap: normal;">Kopie außer Haus</td>
                <td>{{ $l?->ausser_haus ?: 'keine gemeldet (nur lokal auf dem Server)' }}</td></tr>
            @foreach ($testStand as $art => $t)
                <tr><td style="padding-right: 1rem; opacity: .75; overflow-wrap: normal;">Letzter {{ \App\Betrieb\Sicherungstests::ARTEN[$art] }}</td>
                    <td style="{{ $t['ueberfaellig'] ? 'color: #b91c1c; font-weight: 600;' : '' }}">{{ $t['letzter'] ? date('d.m.Y', strtotime($t['letzter'])) : 'noch keiner' }}{{ $t['ueberfaellig'] ? ' (fällig)' : '' }}</td></tr>
            @endforeach
        </table>
        <p style="font-size: .8rem; opacity: .75; margin-top: .35rem;">
            Gesichert wird jede Nacht auf dem Server mit <code>./fundus sichern</code>, zurückgespielt mit <code>./fundus wiederherstellen</code>
            (Anleitung: docs/technik/sicherung.md). Die Wiederherstellung prüft den Migrationsstand der Sicherung gegen die Fundus-Version
            und holt fehlende Migrationen nach.
        </p>
    </div>

    {{-- Auf schmalen Bildschirmen rollt die Tabelle in ihrem Rahmen, statt über den Rand zu laufen (theme.css) --}}
    <div class="fundus-rollbar">
    <table class="fu-tabelle" style="margin-top: .75rem;">
        <thead><tr>
            <th>Zeitpunkt</th><th>Ergebnis</th><th>Bündel</th>
            <th style="text-align: right;">Größe</th><th style="text-align: right;">Dokumente</th>
            <th>Migrationsstand</th><th>Außer Haus</th><th>Meldung</th>
        </tr></thead>
        <tbody>
            @forelse ($laeufe as $lauf)
                <tr>
                    <td style="white-space: nowrap;">{{ $zeit($lauf->zeitpunkt) }}</td>
                    <td style="font-weight: 600; color: {{ $lauf->erfolg ? '#15803d' : '#b91c1c' }};">{{ $lauf->erfolg ? '✔ erfolgreich' : '✖ Fehler' }}</td>
                    <td>{{ $lauf->buendel ?? '–' }}</td>
                    <td style="text-align: right; white-space: nowrap;">{{ $mb($lauf->groesse === null ? null : (int) $lauf->groesse) }}</td>
                    <td style="text-align: right;">{{ $lauf->dokumente ?? '–' }}</td>
                    <td>{{ $lauf->migrationen !== null ? $lauf->migrationen.' · '.$lauf->letzte_migration : '–' }}</td>
                    <td>{{ $lauf->ausser_haus ?: '–' }}</td>
                    <td>{{ $lauf->meldung ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="opacity: .75;">Noch kein Lauf gemeldet.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>
    @if ($tests !== [])
        <h3 style="font-weight: 600; margin-top: .75rem; font-size: .875rem;">Wiederherstellungs- und Ausfalltests</h3>
        <div class="fundus-rollbar">
    <table class="fu-tabelle">
            <thead><tr><th>Am</th><th>Art</th><th>Ergebnis</th><th>Beteiligt</th><th>Bemerkung</th><th>Erfasst von</th></tr></thead>
            <tbody>
                @foreach ($tests as $test)
                    <tr><td>{{ date('d.m.Y', strtotime($test->am)) }}</td><td>{{ \App\Betrieb\Sicherungstests::ARTEN[$test->art] }}</td><td>{{ $test->ergebnis }}</td>
                        <td>{{ $test->beteiligt }}</td><td>{{ $test->bemerkung }}</td><td>{{ $test->name }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
    {{-- Externe Ablage (Fachkonzept 18.5, docs/technik/ablage.md) --}}
    @php
        $ablageFarbe = ['ok' => '#15803d', 'wartet' => '#b45309', 'fehler' => '#b45309', 'gestoert' => '#b91c1c', 'aus' => '#6b7280'];
        $ablageZeichen = ['ok' => '✔', 'wartet' => '…', 'fehler' => '!', 'gestoert' => '✖', 'aus' => '–'];
        $artName = ['dokumente' => 'Dokumentablage', 'export' => 'Vereins-Export', 'import' => 'Import-Ordner'];
        // Freigabeprüfung: grün passt, gelb Hinweis, rot falsch, grau nicht prüfbar
        $freigabeFarbe = ['ok' => '#15803d', 'hinweis' => '#b45309', 'falsch' => '#b91c1c', 'nicht_pruefbar' => '#6b7280', 'nicht_erreichbar' => '#b45309'];
        $freigabeZeichen = ['ok' => '✔', 'hinweis' => '!', 'falsch' => '✖', 'nicht_pruefbar' => '–', 'nicht_erreichbar' => '?'];
    @endphp
    <h2 style="font-weight: 600; margin-top: 1rem;">Externe Ablage (Nextcloud)</h2>
    <div class="fundus-rollbar">
    <table class="fu-tabelle">
        <thead><tr>
            <th>Teil</th><th>Stand</th><th>Ziel</th>
            <th>Letzte erfolgreiche Übertragung</th><th>Freigabe</th>
        </tr></thead>
        <tbody>
            @foreach ($ablage as $name => $a)
                <tr>
                    <td style="white-space: nowrap;">{{ $name }}</td>
                    <td style="font-weight: 600; color: {{ $ablageFarbe[$a['status']] }};">{{ $ablageZeichen[$a['status']] }} {{ $a['text'] }}</td>
                    <td><code>{{ $a['ziel'] ?? '–' }}</code></td>
                    <td style="white-space: nowrap;">{{ $a['letzter_erfolg'] ? $zeit($a['letzter_erfolg']->beginn).' · '.$a['letzter_erfolg']->dateien.' Dateien' : '–' }}</td>
                    @php $f = $freigaben[$name] ?? null; @endphp
                    <td>
                        @if ($f)
                            <span style="font-weight: 600; color: {{ $freigabeFarbe[$f->ergebnis] }};">{{ $freigabeZeichen[$f->ergebnis] }}</span>
                            {{ $f->meldung }}
                            <span style="opacity: .7;">({{ $f->rechte ? 'Rechte: '.$f->rechte.', ' : '' }}geprüft {{ $zeit($f->zeitpunkt) }})</span>
                        @elseif ($a['eingerichtet'])
                            <span style="opacity: .75;">Noch nicht geprüft.</span>
                        @else
                            –
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    </div>
    <p style="font-size: .8rem; opacity: .75; margin-top: .35rem;">
        Fundus schreibt in die Ablage nur neue Dateien: Es benennt nichts um, überschreibt nichts und löscht nichts, außer im Import-Ordner.
        Die Freigaben prüft Fundus jede Nacht und mit „Freigaben prüfen“, nur lesend.
        @if ($loeschlisteOffen > 0)
            <strong>{{ $loeschlisteOffen }} Einträge auf der Löschliste Ablage</strong> warten darauf, von Hand gelöscht zu werden.
        @endif
        Einrichten: docs/technik/ablage.md.
    </p>

    <div class="fundus-rollbar">
    <table class="fu-tabelle" style="margin-top: .5rem;">
        <thead><tr>
            <th>Zeitpunkt</th><th>Teil</th><th>Ergebnis</th>
            <th style="text-align: right;">Dateien</th><th>Meldung</th>
        </tr></thead>
        <tbody>
            @forelse ($ablageLaeufe as $lauf)
                <tr>
                    <td style="white-space: nowrap;">{{ $zeit($lauf->beginn) }}</td>
                    <td>{{ $artName[$lauf->art] ?? $lauf->art }}</td>
                    <td style="font-weight: 600; color: {{ $lauf->erfolg ? '#15803d' : '#b91c1c' }};">{{ $lauf->erfolg ? '✔ erfolgreich' : '✖ Fehler' }}</td>
                    <td style="text-align: right;">{{ $lauf->dateien }}</td>
                    <td>{{ $lauf->meldung ?? '' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" style="opacity: .75;">Noch kein Lauf der Ablage.</td></tr>
            @endforelse
        </tbody>
    </table>
    </div>

    @if ($importe !== [])
        <h3 style="font-weight: 600; margin-top: .75rem; font-size: .875rem;">Zuletzt im Import-Ordner</h3>
        <div class="fundus-rollbar">
    <table class="fu-tabelle">
            <thead><tr>
                <th>Gesehen</th><th>Datei</th><th>Ergebnis</th><th>Hinweis</th>
            </tr></thead>
            <tbody>
                @foreach ($importe as $datei)
                    <tr>
                        <td style="white-space: nowrap;">{{ $zeit($datei->gefunden_am) }}</td>
                        <td>{{ $datei->dateiname }}</td>
                        <td style="color: {{ $datei->ergebnis === 'abgewiesen' ? '#b91c1c' : 'inherit' }};">{{ $datei->ergebnis }}{{ $datei->dokument_id ? ' (Dokument '.$datei->dokument_id.')' : '' }}</td>
                        <td>{{ $datei->ergebnis === 'abgewiesen' ? $datei->grund.' Die Datei bleibt im Import-Ordner liegen.' : ($datei->grund ?? '') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</x-filament-panels::page>

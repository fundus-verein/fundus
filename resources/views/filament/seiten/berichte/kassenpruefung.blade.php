{{--
    Bereich Berichte › Kassenprüfung: Prüfpunkte des Geschäftsjahres und was im Prüfungspaket steckt.
--}}
@php
@endphp

<x-filament-panels::page>
    @if ($geschaeftsjahr === null)
        <p style="font-size: .875rem; color: rgb(107 114 128);">
            Für deinen Prüfungszeitraum gibt es kein Geschäftsjahr. Kassenprüferinnen und Kassenprüfer sehen nur die Jahre,
            für die sie bestellt sind.
        </p>
    @else
        <div class="fundus-kacheln">
            <section class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" style="padding: .5rem .75rem;">
                <h3 style="font-weight: 600; font-size: .9rem; margin: 0 0 .35rem;">Prüfpunkte Geschäftsjahr {{ $geschaeftsjahr->bezeichnung }}</h3>
                <table class="fu-tabelle">
                    {{-- Summe nur, wo der Prüfpunkt eine hat (Eigenbelege, 10.6) --}}
                    <thead><tr><th>Prüfpunkt</th><th style="text-align: right;">Anzahl</th><th style="text-align: right;">Summe</th></tr></thead>
                    <tbody>
                        @foreach ($pruefpunkte as $p)
                            <tr><td>{{ $p[0] }}</td>
                                <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ number_format($p[1], 0, ',', '.') }}</td>
                                <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ isset($p[2]) ? number_format((float) $p[2], 2, ',', '.').' €' : '' }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </section>
            <section class="fi-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10" style="padding: .5rem .75rem; font-size: .8125rem;">
                <h3 style="font-weight: 600; font-size: .9rem; margin: 0 0 .35rem;">Inhalt des Prüfungspakets</h3>
                <ul style="margin: 0; padding-left: 1.1rem; list-style: disc;">
                    <li>Finanzbericht als PDF: Einnahmen und Ausgaben je Sphäre mit Vorjahr, Vermögen, steuerliche Grenzen, Korrekturen</li>
                    <li>Excel-Mappe: Kassenbuch je Buchungszeile, Geldtransfers, Prüfpunkte (ohne Beleg, nicht festgeschrieben, Umsätze ohne Buchung),
                        Kontoabgleiche, Lastschriftläufe{{ $mitBeschluessen ? ', Beschlüsse' : '' }}, Vorgänge ohne Zweitfreigabe,
                        Eigenbelege mit Begründung, Bestätigung und verknüpften Buchungen, Spenden mit Zuwendungsbestätigungen
                        und Abgleich (Bestätigung ohne passende Spende, abweichende Summen)</li>
                    <li>Belege und Kontoauszüge als Dateien</li>
                    <li>Prüfsummen (SHA-256) jeder Datei</li>
                </ul>
                <p style="margin: .4rem 0 0; color: rgb(107 114 128);">
                    Mandate, Bankverbindungen und Anschriften aus der Mitgliederverwaltung sind nicht enthalten; die Kontoauszüge zeigen die Gegenparteien so, wie die Bank sie geliefert hat. Jeder Download steht im Exportprotokoll.
                </p>
            </section>
        </div>
    @endif
</x-filament-panels::page>

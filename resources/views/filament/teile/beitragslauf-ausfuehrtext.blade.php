{{-- Text über der Zusammenfassung im letzten Schritt des Beitragslaufs (Fachkonzept 7.4) --}}
@if ($stand['lauf'] !== null)
    Ausgeführt am {{ date('d.m.Y H:i', (int) strtotime((string) $stand['lauf']->ausgefuehrt_am)) }} von {{ $stand['lauf']->ausgefuehrt_von }}. Die Zahlen sind die gespeicherte Momentaufnahme. Ist der Lauf fehlerhaft, wird er als Ganzes storniert.
    {{-- Wie es weitergeht (Fachkonzept 7.4 Schritt 5, 27.11.2026): Der Lauf schreibt nur Forderungen, Schreiben entstehen danach --}}
    <br>Als Nächstes: Wer per Lastschrift zahlt, bekommt die Vorabankündigung im Lastschriftlauf. Wer überweist, bekommt die Beitragsinformation als Aussendung:
    @if ($selbstzahler > 0)
        <strong>{{ $selbstzahler }} {{ $selbstzahler === 1 ? 'Zahler wartet' : 'Zahler warten' }} noch darauf</strong>@if ($aussendung !== null) (<a href="{{ $aussendung }}" style="text-decoration:underline">Beitragsinformation vorbereiten</a>)@endif.
    @else
        alle mit offenem Beitrag zur Überweisung haben sie schon.
    @endif
@else
    Vorschau, gerechnet {{ now()->format('d.m.Y H:i') }}. Mit „Beitragslauf ausführen“ entstehen {{ $stand['anzahl_forderungen'] }} Forderungen über {{ \App\Support\Anzeige::euro($stand['summe']) }}. Forderungen sind unveränderlich.
    @if ($offen > 0)
        <strong style="color:rgb(220 38 38)">{{ $offen }} Problemfälle sind noch offen</strong> (<a href="{{ $pruefen }}" style="text-decoration:underline">zu den Prüfpunkten</a>); ausführen geht dann nur mit Begründung.
    @else
        Alle Prüfpunkte sind erfüllt.
    @endif
@endif

{{-- Kopf der Soll-Liste im Beitragslauf (Fachkonzept 7.4): Stand, Gruppen zum Anklicken, Abstimmsumme (I66) --}}
@php($datum = fn (string $tag): string => date('d.m.Y', (int) strtotime($tag)))
@if ($lauf === null)
    Vorschau, gerechnet {{ now()->format('d.m.Y H:i') }}. Nichts ist gespeichert; nach Korrekturen neu laden.
@else
    Ausgeführt am {{ date('d.m.Y H:i', (int) strtotime((string) $lauf->ausgefuehrt_am)) }} von {{ $lauf->ausgefuehrt_von }}. Angezeigt wird die gespeicherte Momentaufnahme.
@endif
{{-- Frühere, stornierte Läufe dieses Jahres bleiben nachvollziehbar --}}
@foreach ($stornierte as $l)
    Storniert: Lauf vom {{ $datum((string) $l->ausgefuehrt_am) }} am {{ $datum((string) $l->storniert_am) }} von {{ $l->storniert_von }} („{{ $l->storno_grund }}“).
@endforeach
Zeitraum {{ $datum($stand['von']) }} bis {{ $datum($stand['bis'].' -1 day') }}.<br>
@foreach ($knoepfe as $k)<button type="button" wire:click="$set('gruppe', {{ $k['gruppe'] === null ? 'null' : "'".$k['gruppe']."'" }})" style="margin-right:.9rem;{{ $k['gewaehlt'] ? 'font-weight:600;text-decoration:underline;' : '' }}">{{ $k['text'] }}</button>@endforeach<br>Abstimmsumme: {{ $stand['anzahl'] }} Mitgliedschaften = Summe der Gruppen; {{ $stand['anzahl_forderungen'] }} Forderungen über {{ \App\Support\Anzeige::euro($stand['summe']) }}.

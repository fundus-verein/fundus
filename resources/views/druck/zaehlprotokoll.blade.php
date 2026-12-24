{{-- Kassenzählprotokoll zum Ausdrucken (App\Http\Controllers\Zaehlprotokoll). Keine fremden Schriften oder Skripte. --}}
<!doctype html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Kassenzählprotokoll {{ $a->geldkonto }} {{ date('d.m.Y', strtotime($a->stichtag)) }}</title>
    <style>
        body { font-family: Inter, system-ui, sans-serif; font-size: 11pt; color: #000; background: #fff; max-width: 18cm; margin: 1cm auto; padding: 0 0.5cm; }
        h1 { font-size: 15pt; margin: 0 0 0.2cm; }
        .kopf { color: #444; margin-bottom: 0.5cm; }
        table { border-collapse: collapse; width: 100%; }
        th, td { padding: 0.08cm 0.2cm; border-bottom: 1px solid #ccc; }
        th { text-align: left; }
        td.zahl, th.zahl { text-align: right; font-variant-numeric: tabular-nums; }
        tr.summe td { font-weight: 600; border-top: 2px solid #000; border-bottom: none; }
        .spalten { display: grid; grid-template-columns: 1fr 1fr; gap: 0.8cm; }
        .ergebnis td { border-bottom: none; }
        .unterschriften { display: grid; grid-template-columns: 1fr 1fr; gap: 1.2cm; margin-top: 2cm; }
        .linie { border-top: 1px solid #000; padding-top: 0.1cm; font-size: 9pt; color: #444; }
        .hinweis { font-size: 9pt; color: #444; margin-top: 0.8cm; }
        .knopf { margin: 0.4cm 0; }
        @media print { .knopf { display: none; } body { margin: 0 auto; } }
    </style>
</head>
<body>
    <div class="knopf"><button type="button" onclick="window.print()">Drucken</button></div>

    <h1>Kassenzählprotokoll</h1>
    <div class="kopf">{{ $verein }} · {{ $a->geldkonto }} · Stichtag {{ date('d.m.Y', strtotime($a->stichtag)) }} · Kassenbericht Nr. {{ $a->id }}</div>

    <div class="spalten">
        <table>
            <thead><tr><th>Stück</th><th class="zahl">Anzahl</th><th class="zahl">Betrag</th></tr></thead>
            <tbody>
                @foreach (array_slice($zeilen, 0, 8) as $z)
                    <tr><td>{{ $z['stueck'] }}</td><td class="zahl">{{ $z['anzahl'] ?: '–' }}</td><td class="zahl">{{ $z['anzahl'] ? $euro($z['summe']) : '' }}</td></tr>
                @endforeach
            </tbody>
        </table>
        <table>
            <thead><tr><th>Stück</th><th class="zahl">Anzahl</th><th class="zahl">Betrag</th></tr></thead>
            <tbody>
                @foreach (array_slice($zeilen, 8) as $z)
                    <tr><td>{{ $z['stueck'] }}</td><td class="zahl">{{ $z['anzahl'] ?: '–' }}</td><td class="zahl">{{ $z['anzahl'] ? $euro($z['summe']) : '' }}</td></tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <table class="ergebnis" style="margin-top: 0.6cm; width: 60%; margin-left: auto;">
        <tr class="summe"><td>Gezählt (Kassenbestand)</td><td class="zahl">{{ $euro($a->saldo_ist) }}</td></tr>
        <tr><td>Bestand laut Fundus</td><td class="zahl">{{ $euro($a->saldo_system) }}</td></tr>
        <tr><td>Differenz</td><td class="zahl">{{ $euro($a->differenz) }}</td></tr>
    </table>

    @if ($a->kommentar)
        <p><strong>Erklärung:</strong> {{ $a->kommentar }}</p>
    @endif

    <div class="unterschriften">
        <div class="linie">Gezählt: Datum, Name, Unterschrift<br>(in Fundus erfasst von {{ $a->durchgefuehrt }})</div>
        <div class="linie">Zweite Person: Datum, Name, Unterschrift</div>
    </div>

    <p class="hinweis">Unterschrieben und eingescannt ist dieses Protokoll der Beleg „Kassenzählprotokoll“ zum Kassenbericht Nr. {{ $a->id }}. Die Zahlen stehen unveränderlich in Fundus; ein falscher Kassenbericht wird durch einen neuen ersetzt.</p>
</body>
</html>

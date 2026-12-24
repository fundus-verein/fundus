{{--
    Katalog der Kommunikationszwecke zum Nachlesen (Fachkonzept 11.2; Abgleich „Daten ohne Anzeige“).
    Erwartet: $zwecke (Kommunikationsvorgaben::katalog)
--}}
@php
    use App\Kommunikation\Kommunikationsvorgaben;

    $einwilligung = ['nie' => 'nie', 'immer' => 'immer', 'nichtmitglieder' => 'bei Nichtmitgliedern'];
@endphp
<table class="fu-tabelle">
    <thead>
        <tr style="text-align: left; opacity: .7;">
            <th style="padding: .2rem .5rem;">Zweck</th>
            <th style="padding: .2rem .5rem;">Pflicht</th>
            <th style="padding: .2rem .5rem;">Einwilligung nötig</th>
            <th style="padding: .2rem .5rem;">Standardkanal</th>
            <th style="padding: .2rem .5rem;">Zulässige Kanäle</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($zwecke as $z)
            <tr>
                <td>{{ $z->bezeichnung }}</td>
                <td title="{{ $z->pflicht ? 'Pflichtschreiben: geht auch ohne Einwilligung und trotz „keine Post“' : '' }}">{{ $z->pflicht ? 'ja' : 'nein' }}</td>
                <td>{{ $einwilligung[$z->einwilligung_noetig] ?? $z->einwilligung_noetig }}{{ $z->einwilligung !== null && $z->einwilligung_noetig !== 'nie' ? ' („'.$z->einwilligung.'“)' : '' }}</td>
                <td>{{ Kommunikationsvorgaben::KANAELE[$z->standardkanal] ?? $z->standardkanal }}</td>
                <td>{{ implode(', ', array_map(fn (string $k): string => Kommunikationsvorgaben::KANAELE[$k] ?? $k, $z->kanaele)) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

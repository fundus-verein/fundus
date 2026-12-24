{{--
    Abgelöste Vorlagen mit letzter Fassung und Tag der Ablösung (Abgleich „Daten ohne Anzeige“).
    Erwartet: $vorlagen (Vorlagen::abgeloeste)
--}}
@php
    use App\Kommunikation\Textthemen;
    use App\Support\Anzeige;

@endphp
<table class="fu-tabelle">
    <thead>
        <tr style="text-align: left; opacity: .7;">
            <th style="padding: .2rem .5rem;">Vorlage</th>
            <th style="padding: .2rem .5rem;">Zweck</th>
            <th style="padding: .2rem .5rem;">Art</th>
            <th style="padding: .2rem .5rem;">Letzte Fassung</th>
            <th style="padding: .2rem .5rem;">Abgelöst am</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($vorlagen as $v)
            <tr>
                <td>{{ $v->bezeichnung }}</td>
                <td>{{ $v->zweck_bezeichnung }}</td>
                <td>{{ Textthemen::ARTEN[$v->kanal] ?? $v->kanal }}</td>
                <td>{{ $v->version }}</td>
                <td>{{ Anzeige::zeitpunkt($v->abgeloest_am) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

{{-- Verlauf einer Veranstaltung (Fachkonzept 5.4.12: Verschiebung = Fortschreibung; Stände aus dem Änderungsprotokoll, E-37), siehe Veranstaltungsliste::verlaufAnsicht --}}
<table class="fu-tabelle">
    <thead>
        <tr>
            <th>Geändert am</th>
            <th>Stand</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($zeilen as $z)
            <tr>
                <td class="whitespace-nowrap">{{ $z['zeitraum'] }}</td>
                <td>{{ $z['text'] }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

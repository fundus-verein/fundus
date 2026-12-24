{{-- Projektabrechnung (Fachkonzept 10.10, 10.11), siehe Projektliste::abrechnungAnsicht --}}
@if ($zeilen === [])
    <p class="text-sm text-gray-500">Noch keine Buchungszeilen mit diesem Projekt.</p>
@else
    <table class="fu-tabelle">
        <thead>
            <tr>
                <th>Sphäre</th>
                <th>Kategorie</th>
                <th class="fu-zahl">Einnahmen</th>
                <th class="fu-zahl">Ausgaben</th>
                <th class="fu-zahl">Ergebnis</th>
                <th class="fu-zahl">davon offen</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($zeilen as $z)
                <tr>
                    <td>{{ $z['sphaere'] }}</td>
                    <td>{{ $z['kategorie'] }}</td>
                    <td class="fu-zahl">{{ $z['einnahmen'] }}</td>
                    <td class="fu-zahl">{{ $z['ausgaben'] }}</td>
                    <td class="fu-zahl font-medium">{{ $z['ergebnis'] }}</td>
                    <td class="fu-zahl text-gray-500">{{ $z['offen'] ?? '–' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="mt-2 text-xs text-gray-500">„Offen“ sind Buchungen, die noch nicht festgeschrieben sind. Stornos heben ihre Buchung auf.</p>
@endif

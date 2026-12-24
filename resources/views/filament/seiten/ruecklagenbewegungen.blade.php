{{-- Bewegungen einer Rücklage (Fachkonzept 10.9), siehe Ruecklagenliste::bewegungenAnsicht --}}
@if ($zeilen === [])
    <p class="text-sm text-gray-500">Noch keine Bewegungen. Über „Bilden …“ werden Mittel gebunden.</p>
@else
    <table class="fu-tabelle">
        <thead>
            <tr>
                <th>Stichtag</th>
                <th>Art</th>
                <th class="fu-zahl">Betrag</th>
                <th class="fu-zahl">Stand</th>
                <th>Beschluss</th>
                <th>Bemerkung</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($zeilen as $z)
                <tr @class(['border-t border-gray-200 dark:border-white/10', 'text-gray-400 line-through' => $z['storniert']])>
                    <td class="whitespace-nowrap">{{ $z['stichtag'] }}</td>
                    <td>{{ $z['art'] }}</td>
                    <td class="fu-zahl">{{ $z['betrag'] }}</td>
                    <td class="fu-zahl font-medium">{{ $z['stand'] }}</td>
                    <td class="whitespace-nowrap">{{ $z['beschluss'] ?? '–' }}</td>
                    <td>{{ $z['begruendung'] ?? '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <p class="mt-2 text-xs text-gray-500">Durchgestrichen: storniert. Bewegungen werden nie geändert, Korrekturen laufen als Storno.</p>
@endif

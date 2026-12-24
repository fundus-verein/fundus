{{--
    Verlauf eines Inventargegenstands (Vereinsleben › Inventar › Verlauf): alle Zustände, neueste oben.
    Erwartet: $zustaende (Zeilen von inventargegenstand_zustand mit ab, bis, leihvertrag), $namen (Partner-ID => Name), $heute
--}}
@php
    use App\Partner\Darstellung;
@endphp

<table class="fu-tabelle" style="font-size: .875rem;">
    <thead>
        <tr>
            <th style="width: 13rem;">Zeitraum</th>
            <th>Verbleib</th>
            <th>Standort</th>
            <th>Bei / an</th>
            <th>Leihvertrag, Rückgabe, Begründung</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($zustaende as $z)
            @php $gilt = $z->ab <= $heute && ($z->bis === null || $heute < $z->bis); @endphp
            <tr style="{{ $gilt ? 'font-weight: 600;' : 'opacity: .7;' }}">
                <td>{{ Darstellung::zeitraum($z->ab, $z->bis) }}</td>
                <td>{{ $z->verbleib }}</td>
                <td>{{ $z->standort ?? '–' }}</td>
                <td>{{ $z->partner_id === null ? '–' : ($namen[$z->partner_id] ?? 'Partner '.$z->partner_id) }}</td>
                <td>
                    {{ collect([
                        $z->leihvertrag,
                        $z->rueckgabe_bis === null ? null : 'Rückgabe bis '.Darstellung::datum($z->rueckgabe_bis),
                        $z->begruendung,
                        $z->beschluss === null ? null : 'Beschluss '.$z->beschluss,
                    ])->filter()->join(' · ') ?: '–' }}
                </td>
            </tr>
        @endforeach
    </tbody>
</table>

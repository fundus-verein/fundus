{{--
    Teilnehmer- und Helferliste zum Drucken (Fachkonzept 14.2), siehe App\Filament\Seiten\Vereinsleben\Veranstaltungsdruck.
    Beim Drucken zeigt das Druck-CSS nur den Bereich .fundus-druck (keine Seitenleiste, kein Kopf).
--}}
@php
    use App\Filament\Seiten\Vereinsleben\Veranstaltungsliste;
    $kopf = 'text-align: left; padding: .3rem .5rem; border-bottom: 1px solid #000; font-weight: 600;';
    $zelle = 'padding: .35rem .5rem; border-bottom: 1px solid #999; vertical-align: top;';
@endphp

<x-druckseite :verein="$verein" schrift="11pt">
    <x-slot:titel>{{ $liste === 'helfer' ? 'Helferliste' : 'Teilnehmerliste' }}: {{ $v->bezeichnung }}</x-slot:titel>
        <p style="margin: .25rem 0 .75rem;">
            {{ $zeitraum }}{{ $v->ort ? ' · '.$v->ort : '' }} · Stand {{ $stand }}
            @if ($v->abgesagt) · <strong>abgesagt</strong>@endif
        </p>

        @if ($liste === 'teilnehmer')
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="{{ $kopf }} width: 2.5rem;">Nr.</th>
                        <th style="{{ $kopf }}">Name</th>
                        <th style="{{ $kopf }}">Ort</th>
                        <th style="{{ $kopf }} width: 4rem; text-align: right;">Pers.</th>
                        <th style="{{ $kopf }} width: 4rem; text-align: center;">da</th>
                        <th style="{{ $kopf }}">Bemerkung</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($anmeldungen as $i => $a)
                        <tr>
                            <td style="{{ $zelle }}">{{ $i + 1 }}</td>
                            <td style="{{ $zelle }}">{{ $a->name }}</td>
                            <td style="{{ $zelle }}">{{ $a->ort }}</td>
                            <td style="{{ $zelle }} text-align: right;">{{ $a->personen }}</td>
                            <td style="{{ $zelle }} text-align: center;">{{ $a->status === 'teilgenommen' ? '☒' : '☐' }}</td>
                            <td style="{{ $zelle }}">{{ $a->bemerkung }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" style="{{ $zelle }}">Keine Anmeldungen.</td></tr>
                    @endforelse
                </tbody>
            </table>
            <p style="margin: .5rem 0;">
                Zusammen {{ collect($anmeldungen)->sum('personen') }} Personen{{ $v->teilnehmergrenze !== null ? ' (Grenze '.$v->teilnehmergrenze.')' : '' }}.
            </p>
            @if ($warteliste !== [])
                <h3 style="font-weight: 600; margin: 1rem 0 .25rem;">Warteliste</h3>
                <ol style="margin: 0 0 0 1.25rem;">
                    @foreach ($warteliste as $a)
                        <li>{{ $a->name }} ({{ $a->personen }} Pers.)</li>
                    @endforeach
                </ol>
            @endif
        @else
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr>
                        <th style="{{ $kopf }} width: 11rem;">Zeit</th>
                        <th style="{{ $kopf }}">Dienst</th>
                        <th style="{{ $kopf }} width: 5rem; text-align: right;">besetzt</th>
                        <th style="{{ $kopf }}">Helfer</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($dienste as $d)
                        <tr>
                            <td style="{{ $zelle }}">{{ Veranstaltungsliste::zeitraum($d->beginn, $d->ende) }}</td>
                            <td style="{{ $zelle }}">{{ $d->bezeichnung }}</td>
                            <td style="{{ $zelle }} text-align: right;">{{ $d->besetzt }} / {{ $d->benoetigt }}</td>
                            <td style="{{ $zelle }}">
                                {{ $d->helfer }}
                                @for ($n = $d->besetzt; $n < $d->benoetigt; $n++)
                                    <div style="border-bottom: 1px dotted #999; height: 1.4rem;"></div>
                                @endfor
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" style="{{ $zelle }}">Keine Dienste.</td></tr>
                    @endforelse
                </tbody>
            </table>
        @endif
</x-druckseite>

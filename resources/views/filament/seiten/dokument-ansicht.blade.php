{{--
    Ein Dokument mit Vorschau, Versionen und Bezügen (Fenster „Ansehen“ im Reiter Dokumente, Fachkonzept 11.7).
    Erwartet: $dokument (App\Models\Dokument::liste() oder null), $versionen (dokument_version mit Namen),
    $vorschau (App\Filament\Dokumentvorschau::daten() der neuesten Version oder null),
    $gleich (Dokumente::gleicheDateien: andere Dokumente mit derselben Datei, die die Person sehen darf).

    Vorschau im Dialog statt Download (23.11.2026): Die neueste Version steht links im Rahmen „dokumentvorschau“;
    ein Klick auf eine Version zeigt sie dort. Höhe so, dass der Dialog auf 1366×768 nicht scrollt.
--}}
@php
    use App\Filament\Seiten\PostUndDokumente\Dokumentliste;

    $groesse = fn (int $byte): string => $byte >= 1048576
        ? number_format($byte / 1048576, 1, ',', '.').' MB'
        : number_format(max(1, intdiv($byte, 1024)), 0, ',', '.').' KB';
    $neueste = $versionen->first();
    $hoehe = 'height: calc(100vh - 13rem); min-height: 20rem;';
    // Links nur, wenn es etwas zu zeigen gibt (PDF, Bild, Mail, Kontoauszug …); eine reine XML-Datei bekommt keinen leeren Rahmen
    $zweispaltig = $vorschau !== null && \App\Filament\Dokumentvorschau::zeigtEtwas($vorschau);
@endphp

@if ($dokument === null)
    <p>Dieses Dokument gibt es nicht.</p>
@else
    <div style="display: grid; gap: 1rem; grid-template-columns: {{ $zweispaltig ? 'minmax(0, 2fr) minmax(0, 1fr)' : '1fr' }}; font-size: .875rem;">
        @if ($zweispaltig)
            {{-- Dieselbe Vorschau wie beim Einordnen und im Belegfenster (teile/dokument-vorschau) --}}
            <div>@include('filament.teile.dokument-vorschau', $vorschau)</div>
        @endif

        <div>
            <p style="margin-bottom: .5rem;">
                Nr. {{ $dokument->id }} · {{ $dokument->art ?? 'noch nicht klassifiziert' }} · {{ $dokument->offen ? 'offen' : 'erledigt' }}
                · Eingang {{ date('d.m.Y', strtotime($dokument->eingangsdatum)) }} ({{ $dokument->eingangsweg }})
                @if ($dokument->bezuege)
                    · betrifft {{ $dokument->bezuege }}
                @endif
            </p>

            {{-- Byte-gleiche Datei schon in Fundus (gleicher SHA-256, 24.11.2026); nur ein Hinweis --}}
            @if ($gleich !== [])
                <p style="margin-bottom: .5rem; color: var(--warning-600); font-weight: 600;" title="Gleicher Fingerabdruck (SHA-256): dieselbe Datei, nicht nur gleich aussehend.">
                    ⚠ Gleiche Datei wie
                    @foreach ($gleich as $d)
                        @if ($url = \App\Filament\Querverweise::dokument((int) $d->id))
                            <a href="{{ $url }}" style="text-decoration: underline;">{{ \App\Dokumente\Dokumente::nennen([$d]) }}</a>{{ $loop->last ? '' : ',' }}
                        @else
                            {{ \App\Dokumente\Dokumente::nennen([$d]) }}{{ $loop->last ? '' : ',' }}
                        @endif
                    @endforeach
                </p>
            @endif

            <h3 style="font-weight: 600; margin: .5rem 0 .25rem;">Versionen</h3>
            <table class="fu-tabelle">
                <thead><tr>
                    <th>Nr.</th><th>Datei</th><th>Hochgeladen</th>
                </tr></thead>
                <tbody>
                    @foreach ($versionen as $v)
                        <tr>
                            <td>{{ $v->nummer }}</td>
                            <td style="overflow-wrap: anywhere;">
                                {{-- PDF und Bild öffnen im Rahmen links, alles andere (XML) kommt als Datei --}}
                                <a href="{{ Dokumentliste::dateiadresse($v->id, ! in_array($v->mime, Dokumentliste::ANZEIGBAR, true)) }}"
                                   @if (($vorschau['adresse'] ?? null) !== null && in_array($v->mime, Dokumentliste::ANZEIGBAR, true)) target="dokumentvorschau" @else target="_blank" rel="noopener" @endif
                                   style="text-decoration: underline;">{{ $v->dateiname }}</a>
                                <span style="opacity: .7;">({{ $groesse((int) $v->groesse) }})</span>
                                @if ($v->grund)
                                    <div style="opacity: .7;">{{ $v->grund }}</div>
                                @endif
                            </td>
                            <td>{{ \Illuminate\Support\Carbon::parse($v->hochgeladen_am)->timezone(config('app.timezone'))->format('d.m.Y H:i') }}
                                @if ($v->hochgeladen_von_name) · {{ $v->hochgeladen_von_name }} @endif
                                @if ($v->sichtkontrolle_am)
                                    <div style="opacity: .7;">Sichtkontrolle {{ \Illuminate\Support\Carbon::parse($v->sichtkontrolle_am)->timezone(config('app.timezone'))->format('d.m.Y') }} · {{ $v->sichtkontrolle_von_name }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p style="margin-top: .5rem; opacity: .7; font-size: .75rem; overflow-wrap: anywhere;">
                Prüfsumme der neuesten Version (SHA-256): <code>{{ $neueste?->sha256 }}</code>
            </p>
        </div>
    </div>
@endif

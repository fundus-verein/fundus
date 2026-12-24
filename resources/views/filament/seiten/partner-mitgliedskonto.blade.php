{{--
    Mitgliedskonto in der Übersicht der Partneransicht (Teil von partner-uebersicht): Forderungen, Gutschriften,
    Zahlungen, offen, Saldo (Fachkonzept 7.5, 7.8). Erwartet $konto.
--}}
@php
    use App\Filament\Querverweise;
    use App\Filament\Seiten\BeitraegeUndLastschrift\Lastschriftseite;
    use App\Filament\Seiten\BeitraegeUndLastschrift\Mahnungsliste;
    use App\Filament\Seiten\BeitraegeUndLastschrift\Zahlungseingangsliste;
    use App\Filament\Seiten\Kassenbuch\Buchungsliste;
    use App\Support\Anzeige;

    // Sprünge aus dem Mitgliedskonto (Verknüpfungen V3, 6.12.2026); null ohne Recht auf die Zielseite
    $laufUrl = fn (?int $id): ?string => $id !== null && Lastschriftseite::canAccess() ? Lastschriftseite::getUrl(['lauf' => $id]) : null;
    $link = fn (?string $url, string $text): string => $url === null ? e($text) : '<a href="'.e($url).'" style="text-decoration: underline;">'.e($text).'</a>';
    $wegeName = ['lastschrift' => 'Lastschrift', 'ueberweisung' => 'Überweisung', 'bar' => 'bar'];
    $ich = (int) $this->partner;
    $kopfLinks = array_filter([
        'Zahlungseingänge' => Querverweise::nurPartner(Zahlungseingangsliste::class, $ich, ['alle' => 1]),
        'Mahnungen' => Querverweise::nurPartner(Mahnungsliste::class, $ich),
        'Buchungen' => Querverweise::nurPartner(Buchungsliste::class, $ich),
    ]);
@endphp
    <x-filament::section heading="Mitgliedskonto">
        <x-slot name="afterHeader">
            <span style="font-variant-numeric: tabular-nums; display: inline-flex; gap: .75rem; align-items: baseline; flex-wrap: wrap;">
                @foreach ($kopfLinks as $text => $url)
                    <a href="{{ $url }}" style="font-size: .8125rem; text-decoration: underline;">{{ $text }}</a>
                @endforeach
                <span>Saldo <strong>{{ \App\Support\Anzeige::euro($konto['saldo']) }}</strong> offen</span>
            </span>
        </x-slot>
        @if ($konto['mahnsperre'] !== null)
            <p style="font-size: .8125rem; margin-bottom: .25rem; color: rgb(217,119,6);">
                Mahnsperre bis {{ date('d.m.Y', strtotime($konto['mahnsperre']->bis)) }}{{ $konto['mahnsperre']->grund ? ': '.$konto['mahnsperre']->grund : '' }}
            </p>
        @endif
        <div data-partnerpanel-liste data-partnerpanel-bereich>
        <div style="overflow-x: auto;"><table class="fu-tabelle">
            <thead>
                <tr>
                    <th style="width: 7rem;">fällig</th>
                    <th>Forderung</th>
                    <th style="width: 12rem;">Zeitraum</th>
                    <th style="width: 7rem; text-align: right;">Betrag</th>
                    <th style="width: 7rem; text-align: right;">Gutschrift</th>
                    <th style="width: 7rem; text-align: right;">bezahlt</th>
                    <th style="width: 7rem; text-align: right;">offen</th>
                    <th>Hinweis</th>
                    <th style="width: 1%;"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($konto['forderungen'] as $f)
                    <tr style="{{ $f['fremd'] ? 'opacity: .65;' : '' }}">
                        <td>{{ date('d.m.Y', strtotime($f['faellig_am'])) }}</td>
                        <td>{{ $f['bezug'] ?? 'Forderung' }}</td>
                        <td>{{ date('d.m.Y', strtotime($f['von'])) }} – {{ date('d.m.Y', strtotime($f['bis'])) }}</td>
                        <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ \App\Support\Anzeige::euro($f['betrag']) }}</td>
                        <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ $f['gutschrift'] === '0.00' ? '' : \App\Support\Anzeige::euro($f['gutschrift']) }}</td>
                        <td style="text-align: right; font-variant-numeric: tabular-nums;">{{ $f['bezahlt'] === '0.00' ? '' : \App\Support\Anzeige::euro($f['bezahlt']) }}</td>
                        <td style="text-align: right; font-variant-numeric: tabular-nums; font-weight: 600;">{{ \App\Support\Anzeige::euro($f['offen']) }}</td>
                        <td>
                            @if ($f['fremd'])
                                zahlt {!! $link(Querverweise::partner($f['schuldner_partner_id']), $f['schuldner'] ?? 'ein anderer Partner') !!}
                            @endif
                            @if ($f['im_einzug'])
                                {!! $link($laufUrl($f['wege']['lauf_id']), 'im Lastschrifteinzug') !!}
                            @elseif ($f['im_lauf'] && $f['wege']['lauf_id'] !== null)
                                {!! $link($laufUrl($f['wege']['lauf_id']), 'im Lastschriftlauf') !!}
                            @endif
                            @if ($f['vorlaeufig_bis'] !== null)
                                <span title="Bis zum Ende der Widerspruchsfrist kann das Mitglied die Lastschrift zurückgeben.">Lastschrift vorläufig bis {{ date('d.m.Y', strtotime($f['vorlaeufig_bis'])) }}</span>
                            @endif
                            @if ($f['ausgebucht'] !== '0.00')
                                ausgebucht {{ \App\Support\Anzeige::euro($f['ausgebucht']) }}
                            @elseif ($f['ausbuchung'] === 'wartet')
                                Ausbuchung wartet auf Freigabe
                            @endif
                            {{ implode('; ', $f['gutschriftgruende']) }}
                            @if ($f['vermerke'] !== [])
                                {{ count($f['vermerke']) === 1 ? '1 Vermerk' : count($f['vermerke']).' Vermerke' }}
                                @include('filament.teile.vermerk', ['text' => implode("\n", $f['vermerke'])])
                            @endif
                        </td>
                        {{-- Ausbuchen auch vor der letzten Mahnstufe (7.10, 5.12.2026); nicht, solange ein Lastschriftlauf einzieht --}}
                        <td style="white-space: nowrap; text-align: right;">
                            {{-- Zahlung vom Mitglied aus zuordnen (V5, 6.12.2026) --}}
                            @if (! $f['im_lauf'] && \App\Kassenbuch\Betrag::cent($f['offen']) > 0)
                                {{ ($this->forderungZahlungZuordnenAction)(['forderung' => $f['id']]) }}
                            @endif
                            @if ($f['ausbuchung'] === null && ! $f['im_lauf'] && \App\Kassenbuch\Betrag::cent($f['offen']) > 0)
                                {{ ($this->forderungAusbuchenAction)(['forderung' => $f['id']]) }}
                            @endif
                        </td>
                    </tr>
                    @php
                        $w = $f['wege'];
                        $teile = [];
                        foreach ($w['zahlungen'] as $z) {
                            $ziel = $z->buchung_id !== null ? Querverweise::buchung((int) $z->buchung_id) : ($z->kontoumsatz_id !== null ? Querverweise::kontoumsatz((int) $z->kontoumsatz_id) : ($z->lauf_id !== null ? $laufUrl((int) $z->lauf_id) : null));
                            $teile[] = $link($ziel, ($z->guthaben_id !== null ? 'aus Guthaben' : ($wegeName[$z->zahlweg] ?? $z->zahlweg)).' '.date('d.m.Y', strtotime($z->tag)).' '.Anzeige::euro($z->betrag));
                        }
                        foreach ($w['ruecklastschriften'] as $r) {
                            $teile[] = $link(Lastschriftseite::canAccess() ? Lastschriftseite::getUrl(['ruecklaeufer' => 1]) : null,
                                'Rücklastschrift '.$r->grund_code.' am '.date('d.m.Y', strtotime($r->tag))).($r->grund ? ' ('.e($r->grund).')' : '');
                        }
                        foreach ($w['beschluesse'] as $b) {
                            $teile[] = $link(Querverweise::beschluss((int) $b->id), 'Ausbuchung auf Beschluss '.$b->nummer);
                        }
                        foreach ($w['mahnungen'] as $m) {
                            $teile[] = $link(Querverweise::nurPartner(Mahnungsliste::class, $f['schuldner_partner_id']), $m->bezeichnung.' am '.date('d.m.Y', strtotime($m->tag)));
                        }
                    @endphp
                    @if ($teile !== [])
                        <tr style="{{ $f['fremd'] ? 'opacity: .65;' : '' }}">
                            <td style="padding: 0 .5rem .2rem;"></td>
                            <td colspan="8" style="padding: 0 .5rem .2rem; font-size: .75rem; opacity: .8;">{!! implode(' · ', $teile) !!}</td>
                        </tr>
                    @endif
                @endforeach
            </tbody>
        </table></div>
        </div>
        <p style="font-size: .75rem; opacity: .7; margin-top: .25rem;">
            Summe {{ \App\Support\Anzeige::euro($konto['summe']) }}, Gutschriften {{ \App\Support\Anzeige::euro($konto['gutschriften']) }}, Zahlungen {{ \App\Support\Anzeige::euro($konto['zahlungen']) }}@if ($konto['ausgebucht'] !== '0.00'), ausgebucht {{ \App\Support\Anzeige::euro($konto['ausgebucht']) }} (zählt nicht im Saldo)@endif.
            @if ($konto['guthaben'] !== '0.00')
                <strong>Guthaben {{ \App\Support\Anzeige::euro($konto['guthaben']) }}</strong> aus Überzahlung, wird mit der nächsten Forderung verrechnet.
            @endif
            Ausgegraut: Forderungen für diese Mitgliedschaft, die ein anderer zahlt; sie zählen bei ihm.
            Eine Lastschrift zählt als Zahlung, sobald die Sammelgutschrift im Kassenbuch gebucht und zugeordnet ist; bis dahin „im Lastschrifteinzug“.
        </p>
    </x-filament::section>

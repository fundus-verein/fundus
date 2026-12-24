{{--
    Reiter „Übersicht“ der Partneransicht (26.11.2026, Variante B): Stammdaten, Mitgliedschaft und Beitrag & Bank
    in einer Tabelle mit Gruppenzeilen, darunter das Mitgliedskonto. Ersetzt die früheren Reiter „Stammdaten“,
    „Mitgliedschaft“ und „Beiträge & Bank“ und den Kurzüberblick darüber. Gleiche Spalten für alles (Merkmal, Wert,
    Zeitraum, Knöpfe), „… hinzufügen“ in der Gruppenzeile (18.11.2026), Verlauf je Zeile aufklappbar.
    Erwartet die Daten aus PartnerAnsicht::getViewData.
--}}
@php
    use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragsvereinbarungsliste;
    use App\Filament\Seiten\Mitglieder\Mitgliedschaftsschritte;
    use App\Lastschrift\Bankverbindungen;
    use App\Lastschrift\Mandate;
    use App\Partner\Anschriftenart;
    use App\Partner\Darstellung;
    use App\Portal\Portalstatus;
    use App\Support\Anzeige;
    use App\Support\Iban;

    // Gruppenzeile: grau hinterlegt, Titel links, Knöpfe rechts
    $gruppenzeile = 'padding: .3rem .5rem; background: rgba(127,127,127,.06); border-top: 1px solid rgba(127,127,127,.3); font-size: .8125rem; font-weight: 600;';
    // Die häufigsten Schritte einer Mitgliedschaft stehen direkt da, die übrigen unter „Weitere Schritte“
    $direkteSchritte = ['annehmen', 'ablehnen', 'reaktivieren', 'kuendigen'];
    // IBAN gekürzt, voll erst nach „IBAN zeigen“ (26.11.2026; der Klick steht im Zugriffsprotokoll)
    $iban = fn (string $wert): string => $ibanVoll ? Bankverbindungen::ibanAnzeigen($wert) : Iban::gekuerzt($wert);
@endphp

<x-filament::section>
    <div style="overflow-x: auto;"><table class="fu-tabelle">
        <thead>
            <tr>
                <th style="width: 10rem;">Merkmal</th>
                <th>Wert</th>
                <th style="width: 12.5rem;">Zeitraum</th>
                <th></th>
            </tr>
        </thead>

        {{-- ===== Person ===== --}}
        <tbody>
            <tr>
                <td colspan="4" style="{{ $gruppenzeile }}">
                    <div style="display: flex; gap: .75rem; align-items: center; flex-wrap: wrap;">
                        <span>{{ $typ->bezeichnung() }}</span>
                        <span style="display: inline-flex; flex-wrap: wrap; gap: .4rem; margin-left: auto; font-weight: 400;">
                            {{ $this->anschriftHinzufuegenAction }}
                            {{ $this->emailHinzufuegenAction }}
                            {{ $this->telefonHinzufuegenAction }}
                            {{ $this->notizAnlegenAction }}
                        </span>
                    </div>
                </td>
            </tr>
        </tbody>
        @foreach ($gruppen as $eintrag)
            @include('filament.seiten.partner-stammzeilen', ['titel' => $eintrag['gruppe']->bezeichnung(), 'gruppe' => $eintrag['gruppe'], 'verlauf' => $eintrag['verlauf'], 'schluessel' => $eintrag['schluessel'], 'beenden' => false, 'zuletzt' => $zuletzt[$eintrag['gruppe']->tabelle()] ?? []])
        @endforeach
        @foreach ($mehrfach as $eintrag)
            @php
                $mehrfachTitel = match ($eintrag['gruppe']) {
                    \App\Partner\Merkmalsgruppe::Anschrift => 'Anschrift',
                    \App\Partner\Merkmalsgruppe::Email => 'E-Mail',
                    default => 'Telefon',
                };
            @endphp
            @forelse ($eintrag['anker'] as $anker)
                @include('filament.seiten.partner-stammzeilen', [
                    'titel' => $anker['art'] === null ? $mehrfachTitel : Anschriftenart::from($anker['art'])->bezeichnung(),
                    'gruppe' => $eintrag['gruppe'], 'verlauf' => $anker['verlauf'], 'schluessel' => $anker['id'], 'beenden' => true, 'zuletzt' => $zuletzt[$eintrag['gruppe']->tabelle()] ?? [],
                ])
            @empty
                <tbody><tr>
                    <td style="font-weight: 600;">{{ $mehrfachTitel }}</td>
                    <td colspan="3" style="opacity: .7;">Keine erfasst.</td>
                </tr></tbody>
            @endforelse
        @endforeach
        <tbody>
            {{-- Versand (V13, 6.12.2026): wie der Verein die Person erreicht, nur die Abweichungen einzeln; alle Zwecke im Reiter „Kommunikation“ --}}
            <tr>
                <td style="font-weight: 600;">Versand</td>
                <td colspan="2">@include('filament.teile.versandwege', ['versand' => $kommunikation['versand']])</td>
                <td style="text-align: right; white-space: nowrap; vertical-align: top;">
                    <span style="display: inline-flex; gap: .75rem;">
                        @foreach (['brief', 'email'] as $alleKanal)
                            @if (! str_starts_with((string) $kommunikation['versand']['grundweg'], \App\Kommunikation\Kommunikationsvorgaben::KANAELE[$alleKanal]))
                                {{ ($this->versandAllesAction)(['kanal' => $alleKanal]) }}
                            @endif
                        @endforeach
                    </span>
                </td>
            </tr>
            {{-- Zugang zum Mitgliederportal (26.11.2026); stand vorher im Kurzüberblick --}}
            @if ($portal !== null)
                <tr>
                    <td style="font-weight: 600;">Portal</td>
                    <td colspan="3">
                        <x-filament::badge :color="$portal['status']->farbe()" size="sm" style="display: inline-flex;">
                            {{ $portal['status'] === Portalstatus::Zugang && $portal['seit'] !== null ? 'Zugang seit '.Darstellung::datum($portal['seit']) : $portal['status']->bezeichnung() }}
                        </x-filament::badge>
                    </td>
                </tr>
            @endif
            {{-- Freie Merkmale des Partners (5.4.1): Wert am Stichtag; nur Merkmale, die die Person sehen darf --}}
            @foreach ($merkmale as $mm)
                <tr>
                    <td style="font-weight: 600;">{{ $mm['definition']->bezeichnung }}</td>
                    <td>
                        @if ($mm['anzeige'] !== null)
                            <span style="font-weight: 600;">{{ $mm['anzeige'] }}</span>
                        @else
                            <span style="opacity: .5;">–</span>
                        @endif
                    </td>
                    <td style="white-space: nowrap;">{{ $mm['anzeige'] !== null ? Darstellung::zeitraum($mm['ab'], $mm['bis']) : '' }}</td>
                    <td style="text-align: right; white-space: nowrap;">
                        {{ ($this->merkmalSetzenAction)(['definition' => $mm['definition']->id]) }}
                        @if ($mm['wert'] !== null)
                            {{ ($this->merkmalBeendenAction)(['definition' => $mm['definition']->id]) }}
                        @endif
                    </td>
                </tr>
            @endforeach
            {{-- Rollen am Stichtag (18.12.2026): abgeleitete ohne Knopf (sie folgen aus Typ, Mitgliedschaft, Amt),
                 gepflegte mit Zeitraum und „Beenden …“ --}}
            @forelse ($rollen as $r)
                <tr>
                    <td style="font-weight: 600;">{{ $loop->first ? 'Rollen' : '' }}</td>
                    <td>
                        <span style="font-weight: 600;">{{ $r->bezeichnung }}</span>
                        @if ($r->abgeleitet)
                            <span style="opacity: .6;">{{ ['organisation' => 'aus dem Partnertyp', 'mitglied' => 'aus der Mitgliedschaft', 'vorstand' => 'aus dem Amt'][$r->rolle] ?? '' }}</span>
                        @endif
                    </td>
                    <td style="white-space: nowrap;">{{ $r->abgeleitet ? '' : Darstellung::zeitraum($r->ab, $r->bis) }}</td>
                    <td style="text-align: right; white-space: nowrap;">
                        <span style="display: inline-flex; gap: .75rem; align-items: center;">
                            @unless ($r->abgeleitet)
                                {{ ($this->rolleBeendenAction)(['rolle' => $r->rolle]) }}
                            @endunless
                            @if ($loop->last)
                                {{ $this->rolleGebenAction }}
                            @endif
                        </span>
                    </td>
                </tr>
            @empty
                <tr>
                    <td style="font-weight: 600;">Rollen</td>
                    <td colspan="2" style="opacity: .7;">Keine Rolle.</td>
                    <td style="text-align: right; white-space: nowrap;">{{ $this->rolleGebenAction }}</td>
                </tr>
            @endforelse
            {{-- Gruppen (5.4.1) am Stichtag; regelbasierte sind berechnet und lassen sich hier nicht ändern --}}
            @if ($gruppenzugehoerigkeiten !== null)
                @forelse ($gruppenzugehoerigkeiten as $g)
                    <tr>
                        <td style="font-weight: 600;">{{ $loop->first ? 'Gruppen' : '' }}</td>
                        <td>
                            <a href="{{ \App\Filament\Seiten\Mitglieder\Gruppenmitglieder::getUrl(['gruppe' => $g->gruppe_id, 'stichtag' => $tag]) }}" style="text-decoration: underline; font-weight: 600;">{{ $g->bezeichnung }}</a>
                            @if ($g->art === 'regelbasiert')
                                <span style="opacity: .6;">berechnet aus der Regel der Gruppe</span>
                            @elseif ($g->rolle)
                                <span style="opacity: .75;">{{ $g->rolle }}</span>
                            @endif
                        </td>
                        <td style="white-space: nowrap;">{{ $g->art === 'regelbasiert' ? '' : Darstellung::zeitraum($g->ab, $g->bis) }}</td>
                        <td style="text-align: right; white-space: nowrap;">
                            <span style="display: inline-flex; gap: .75rem; align-items: center;">
                                @if ($g->art === 'manuell')
                                    {{ ($this->gruppeAustragenAction)(['gruppe' => $g->gruppe_id]) }}
                                @endif
                                @if ($loop->last)
                                    {{ $this->gruppeAufnehmenAction }}
                                @endif
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td style="font-weight: 600;">Gruppen</td>
                        <td colspan="2" style="opacity: .7;">In keiner Gruppe.</td>
                        <td style="text-align: right; white-space: nowrap;">{{ $this->gruppeAufnehmenAction }}</td>
                    </tr>
                @endforelse
            @endif
            {{-- Notizen zur Person (5.4.10, 6.4): unveränderlich, neueste zuerst; z. B. der Hinweis aus dem Altsystem --}}
            @foreach ($notizen as $n)
                <tr>
                    <td style="font-weight: 600;">{{ $loop->first ? 'Notizen' : '' }}</td>
                    <td colspan="2" style="white-space: pre-line;">{{ $n->text }}</td>
                    <td style="text-align: right; opacity: .7; white-space: nowrap;">{{ date('d.m.Y', strtotime($n->datum)) }}</td>
                </tr>
            @endforeach
        </tbody>

        {{-- ===== Mitgliedschaften (Fachkonzept 6) ===== --}}
        @forelse ($mitgliedschaften as $m)
            @php
                $direkt = array_slice(array_values(array_intersect($m['schritte'], $direkteSchritte)), 0, 2);
                $weitere = array_values(array_diff($m['schritte'], $direkt));
            @endphp
            <tbody>
                <tr>
                    <td colspan="4" style="{{ $gruppenzeile }}">
                        <div style="display: flex; gap: .75rem; align-items: center; flex-wrap: wrap;">
                            <span>Mitgliedschaft Nr. {{ $m['nummer'] }}</span>
                            @if ($m['anzeige'] !== null)
                                <x-filament::badge :color="$m['anzeige']->farbe()" size="sm">heute {{ $m['anzeige']->bezeichnung() }}</x-filament::badge>
                            @endif
                            <span style="display: inline-flex; flex-wrap: wrap; gap: .4rem; margin-left: auto; font-weight: 400;">
                                @foreach ($direkt as $schritt)
                                    {{ ($this->schrittAction)(['mitgliedschaft' => $m['id'], 'schritt' => $schritt]) }}
                                @endforeach
                                @if ($weitere !== [])
                                    <x-filament-actions::group
                                        :actions="array_map(fn (string $schritt) => ($this->schrittAction)(['mitgliedschaft' => $m['id'], 'schritt' => $schritt]), $weitere)"
                                        label="Weitere Schritte" icon="heroicon-m-chevron-down" color="gray" size="sm" button />
                                @endif
                            </span>
                        </div>
                    </td>
                </tr>
            </tbody>
            @include('filament.seiten.partner-zeitreihe', [
                'titel' => 'Status', 'verlauf' => $m['status'],
                'text' => fn ($z) => Mitgliedschaftsschritte::statusText($z).($z->bezug ? ' · '.\App\Protokoll\Protokollanzeige::bezug($z->bezug) : ''),
                'unter' => implode(' ', array_column($m['ausschluss'] ?? [], 'text')) ?: null,
            ])
            @include('filament.seiten.partner-zeitreihe', [
                'titel' => 'Mitgliedsart', 'verlauf' => $m['arten'],
                'text' => fn ($z) => $z->bezeichnung ?? '–',
            ])
            {{-- Freie Merkmale dieser Mitgliedschaft (5.4.1) --}}
            <tbody>
                @foreach ($m['merkmale'] as $mm)
                    <tr>
                        <td style="font-weight: 600;">{{ $mm['definition']->bezeichnung }}</td>
                        <td>
                            @if ($mm['anzeige'] !== null)
                                <span style="font-weight: 600;">{{ $mm['anzeige'] }}</span>
                            @else
                                <span style="opacity: .5;">–</span>
                            @endif
                        </td>
                        <td style="white-space: nowrap;">{{ $mm['anzeige'] !== null ? Darstellung::zeitraum($mm['ab'], $mm['bis']) : '' }}</td>
                        <td style="text-align: right; white-space: nowrap;">
                            {{ ($this->merkmalSetzenAction)(['definition' => $mm['definition']->id, 'mitgliedschaft' => $m['id']]) }}
                            @if ($mm['wert'] !== null)
                                {{ ($this->merkmalBeendenAction)(['definition' => $mm['definition']->id, 'mitgliedschaft' => $m['id']]) }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        @empty
            <tbody>
                <tr><td colspan="4" style="{{ $gruppenzeile }}">Mitgliedschaft</td></tr>
                <tr><td colspan="4" style="opacity: .7;">Keine. Aufnehmen über „Mitgliedschaft aufnehmen“ oben.</td></tr>
            </tbody>
        @endforelse

        {{-- ===== Beitrag & Bank (5.4.3, 5.4.4, 8.2) ===== --}}
        @if ($beitraege !== null || $bankverbindungen !== null)
            <tbody>
                <tr>
                    <td colspan="4" style="{{ $gruppenzeile }}">
                        <div style="display: flex; gap: .75rem; align-items: center; flex-wrap: wrap;">
                            <span>{{ $bankverbindungen !== null ? 'Beitrag & Bank' : 'Beitrag' }}</span>
                            @if ($bankverbindungen !== null)
                                <span style="display: inline-flex; flex-wrap: wrap; gap: .4rem; margin-left: auto; font-weight: 400;">
                                    @if (! $ibanVoll && $bankverbindungen !== [])
                                        <x-filament::button wire:click="ibanZeigen" size="sm" color="gray" icon="heroicon-o-eye"
                                            tooltip="Zeigt die IBAN ganz; das steht im Zugriffsprotokoll.">IBAN zeigen</x-filament::button>
                                    @endif
                                    {{ $this->bankverbindungHinzufuegenAction }}
                                    {{ $this->mandatErteilenAction }}
                                </span>
                            @endif
                        </div>
                    </td>
                </tr>
            </tbody>

            {{-- Beitragsvereinbarungen: geändert wird hier, mit demselben Dialog wie in der Liste Vereinbarungen & Mandate (5.12.2026) --}}
            @foreach ($beitraege['eigene'] ?? [] as $b)
                @php
                    if ($b['id'] === null) {
                        $knoepfe = [($this->beitragVereinbarenAction)(['mitgliedschaft' => $b['mitgliedschaft_id'], 'beitragsart' => $b['beitragsart_id']])];
                    } else {
                        $knoepfe = [($this->beitragAendernAction)(['vereinbarung' => $b['id']])];
                        // Beitragsfrei stellen nur, solange nicht schon befreit (Härtefall, Ehrenmitglied, 7.2)
                        $letzter = $b['verlauf'] === [] ? null : $b['verlauf'][array_key_last($b['verlauf'])];
                        if ($letzter !== null && $letzter->befreiungsgrund === null) {
                            $knoepfe[] = ($this->beitragsfreiAction)(['vereinbarung' => $b['id']]);
                        }
                        // Ungeklärter Unterschied zu einem schon erhobenen Beitrag, z. B. nach „Später klären“
                        if (($fall = $this->beitragsfallZu($b['id'])) !== null) {
                            $knoepfe[] = ($this->beitragsfallAction)($fall);
                        }
                    }
                @endphp
                @include('filament.seiten.partner-zeitreihe', [
                    'titel' => $b['beitragsart'].(count($mitgliedschaften) > 1 ? ' (Nr. '.$b['mitgliedsnummer'].')' : ''),
                    'verlauf' => $b['verlauf'],
                    'text' => fn ($z) => Beitragsvereinbarungsliste::zustandText($z),
                    'leer' => 'keine Vereinbarung',
                    'aktionen' => $knoepfe,
                ])
            @endforeach
            @if (($beitraege['eigene'] ?? null) === [])
                <tbody><tr>
                    <td style="font-weight: 600;">Beitrag</td>
                    <td colspan="3" style="opacity: .7;">Keiner; ohne Mitgliedschaft gibt es keinen Beitrag.</td>
                </tr></tbody>
            @endif

            {{-- Bankverbindungen: nur mit dem Recht „Bankdaten sehen“ --}}
            @if ($bankverbindungen !== null)
                @forelse ($bankverbindungen as $bv)
                    @include('filament.seiten.partner-zeitreihe', [
                        'titel' => 'Bankverbindung', 'verlauf' => $bv['verlauf'],
                        'text' => fn ($z) => $iban($z->iban).($z->bic ? ' · '.$z->bic : '').($z->kontoinhaber ? ' · Inhaber '.$z->kontoinhaber : ''),
                        'aktionen' => [($this->bankverbindungAendernAction)(['schluessel' => $bv['id']]), ($this->bankverbindungBeendenAction)(['schluessel' => $bv['id']])],
                    ])
                    {{-- Gleiches Konto bei anderen Personen: Hinweis, keine Dublette (Fachkonzept 6.4, 26.11.2026) --}}
                    @if (($kontoteiler[$bv['id']] ?? []) !== [])
                        <tbody><tr><td colspan="4">{!! \App\Filament\Seiten\Mitglieder\Kontohinweis::html($kontoteiler[$bv['id']]) !!}</td></tr></tbody>
                    @endif
                @empty
                    <tbody><tr>
                        <td style="font-weight: 600;">Bankverbindung</td>
                        <td colspan="3" style="opacity: .7;">Keine erfasst.</td>
                    </tr></tbody>
                @endforelse
            @endif

            {{-- SEPA-Mandate: Partner als Zahlungspflichtiger; zeigen die IBAN, darum dasselbe Recht --}}
            @foreach ($mandate ?? [] as $eintrag)
                @php
                    $mandat = $eintrag['mandat'];
                    $jetzt = collect($eintrag['verlauf'])->first(fn ($z) => $z->ab <= $tag && ($z->bis === null || $tag < $z->bis));
                    $letzter = collect($eintrag['verlauf'])->last();
                    // Mandatsaktionen direkt an der Zeile wie bei der Bankverbindung, nicht im ⋯-Menü (2.12.2026). Korrekturen stehen klein am Kleingedruckten, das sie betreffen.
                    $knoepfe = [];
                    // Verfallen oder gesperrt: um ein neues Mandat bitten (Abkürzung A10)
                    if ($jetzt !== null && in_array($jetzt->status, \App\Lastschrift\Mandatsbitten::STAENDE, true)) {
                        $knoepfe[] = ($this->mandatErbittenAction)(['schluessel' => $mandat->id]);
                    }
                    if ($jetzt !== null && in_array($jetzt->status, ['aktiv', 'gesperrt'], true)) {
                        $knoepfe[] = ($this->mandatKontoWechselnAction)(['schluessel' => $mandat->id]);
                        $knoepfe[] = ($this->mandatStatusAction)(['schluessel' => $mandat->id, 'status' => $jetzt->status === 'aktiv' ? 'gesperrt' : 'aktiv']);
                        $knoepfe[] = ($this->mandatStatusAction)(['schluessel' => $mandat->id, 'status' => 'widerrufen']);
                    }
                    // Irrtümlich erfassten Widerruf zurücknehmen (Korrektur, 21.11.2026); zählt der letzte Zustand
                    if ($letzter !== null && $letzter->status === 'widerrufen' && count($eintrag['verlauf']) > 1) {
                        $knoepfe[] = ($this->mandatWiderrufZuruecknehmenAction)(['schluessel' => $mandat->id]);
                    }
                    // Kleine Links im Kleingedruckten: kurze Beschriftung, kein Symbol; Dialogtitel bleiben die langen
                    $klein = fn (\Filament\Actions\Action $a, string $text): \Filament\Actions\Action => $a->label($text)->icon(null)->size('xs')->color('primary');
                    // Erteilung (falsch erfasst korrigieren, 27.11.2026; Bestätigung nachträglich erzeugen, 21.11.2026)
                    $erteilung = 'erteilt '.date('d.m.Y', strtotime($mandat->erteilt_am)).', '.(Mandate::ZWECKE[$mandat->zweck] ?? $mandat->zweck)
                        .', '.$mandat->mandatsart.', '.(Mandate::WEGE[$mandat->erteilungsweg] ?? $mandat->erteilungsweg).', '.$mandat->mandatstext_fassung
                        .(filled($mandat->bisherige_mandatsreferenz) ? ', bisher '.$mandat->bisherige_mandatsreferenz : '');
                    $unter = [['text' => $erteilung, 'aktionen' => array_values(array_filter([
                        $klein(($this->mandatErteilungKorrigierenAction)(['schluessel' => $mandat->id]), 'korrigieren'),
                        $jetzt !== null && $jetzt->status === 'aktiv' ? $klein(($this->mandatBestaetigenAction)(['schluessel' => $mandat->id]), 'Bestätigung erzeugen') : null,
                    ]))]];
                    // Vorabankündigung (8.3 Schritt 4)
                    $ank = $ankuendigungen[$mandat->id] ?? null;
                    if ($ank !== null && ($ank['letzte'] !== null || $ank['hinweis'] !== null || ($ank['altsystem'] ?? null) !== null)) {
                        $l = $ank['letzte'];
                        $text = 'Vorabankündigung: '.match (true) {
                            $l !== null => Anzeige::euro((string) $l->betrag).' '
                                .($l->art === 'dauer' ? 'jährlich zum '.date('d.m.', strtotime($l->termin)).', Dauerankündigung' : 'zum '.date('d.m.Y', strtotime($l->termin)).', Einzelankündigung')
                                .' vom '.date('d.m.Y', strtotime($l->angekuendigt_am))
                                .($l->kanal === 'anders' ? ' '.$l->ziel : ' per '.(['email' => 'E-Mail', 'brief' => 'Brief', 'portal' => 'Portal'][$l->kanal] ?? $l->kanal))
                                .(($l->korrigiert ?? false) ? ' (korrigiert)' : '')
                                .($ank['im_ausgang'] ? ' (liegt noch im Ausgang)' : ''),
                            ($ank['altsystem'] ?? null) !== null => Anzeige::euro((string) $ank['altsystem']['betrag']).' jährlich, Dauerankündigung aus dem Altsystem',
                            default => 'noch keine',
                        };
                        if ($ank['naechster_termin'] !== null) {
                            $text .= $ank['hinweis'] === null
                                ? ', deckt den Einzug am '.date('d.m.Y', strtotime($ank['naechster_termin'])).' ab'
                                : '. Einzug am '.date('d.m.Y', strtotime($ank['naechster_termin'])).' ('.Anzeige::euro((string) $ank['betrag']).') muss neu angekündigt werden: '.$ank['hinweis'];
                        }
                        // Eine Ankündigung, die noch im Ausgang liegt, ist nicht hinaus; die bearbeitet oder verwirft man dort
                        $unter[] = ['text' => $text, 'aktionen' => $l !== null && ! $ank['im_ausgang']
                            ? [$klein(($this->ankuendigungKorrigierenAction)(['schluessel' => $mandat->id, 'ankuendigung' => $l->id]), 'korrigieren')] : []];
                    }
                @endphp
                @include('filament.seiten.partner-zeitreihe', [
                    'titel' => 'SEPA-Mandat', 'verlauf' => $eintrag['verlauf'],
                    'text' => fn ($z) => $mandat->mandatsreferenz.($z->iban !== null ? ' · '.$iban($z->iban) : '').($z->grund ? ' · '.$z->grund : ''),
                    'abzeichen' => fn ($z) => [$z->status, match ($z->status) { 'aktiv' => 'success', 'gesperrt' => 'warning', 'widerrufen' => 'danger', default => 'gray' }],
                    'unter' => $unter,
                    'aktionen' => $knoepfe,
                ])
            @endforeach
            @if ($mandate === [])
                <tbody><tr>
                    <td style="font-weight: 600;">SEPA-Mandat</td>
                    <td colspan="3" style="opacity: .7;">Keins erfasst.</td>
                </tr></tbody>
            @endif
        @endif

        {{-- ===== Spenden (9.1, 9.2; Abkürzung A7, 28.11.2026): nur mit „Kassenbuch einzeln sehen“ ===== --}}
        @if ($spenden !== null)
            <tbody>
                <tr>
                    <td colspan="4" style="{{ $gruppenzeile }}">
                        <div style="display: flex; gap: .75rem; align-items: center; flex-wrap: wrap;">
                            <span>Spenden</span>
                            <span style="display: inline-flex; flex-wrap: wrap; gap: .4rem; margin-left: auto; font-weight: 400;">
                                {{ $this->spendeErfassenAction }}
                                {{ $this->bestaetigungAusstellenAction }}
                                {{-- Filament gibt eine verborgene Aktion hier trotzdem (ausgegraut) aus, darum selbst prüfen --}}
                                @if ($spenden['ohneDank'] !== null)
                                    {{ $this->spendeDankenAction }}
                                @endif
                            </span>
                        </div>
                    </td>
                </tr>
                @if ($spenden['anzahl'] === 0)
                    <tr>
                        <td style="font-weight: 600;">Spenden</td>
                        <td colspan="3" style="opacity: .7;">Keine erfasst.</td>
                    </tr>
                @else
                    <tr>
                        <td style="font-weight: 600;">Summe je Jahr</td>
                        <td colspan="3">
                            @foreach ($spenden['jahre'] as $jahr => $j)
                                <span style="white-space: nowrap;"><span style="font-weight: 600;">{{ $jahr }}:</span> {{ Anzeige::euro($j['summe']) }} <span style="opacity: .7;">({{ $j['anzahl'] }})</span></span>@if (! $loop->last)<span style="opacity: .5;"> · </span>@endif
                            @endforeach
                        </td>
                    </tr>
                    @foreach ($spenden['spenden'] as $s)
                        <tr>
                            <td style="font-weight: 600;">{{ $loop->first ? 'Letzte Spenden' : '' }}</td>
                            <td style="{{ $s->storniert_am !== null ? ' text-decoration: line-through; opacity: .6;' : '' }}">
                                {{-- Zur Buchung der Spende (Geldspende) oder zur Verrechnung (Aufwandsspende); Verknüpfungen V12 --}}
                                @php($spendeBuchung = \App\Filament\Querverweise::buchung(($s->buchung_id ?? $s->verrechnung) === null ? null : (int) ($s->buchung_id ?? $s->verrechnung)))
                                @if ($spendeBuchung !== null)
                                    <a href="{{ $spendeBuchung }}" style="font-weight: 600; text-decoration: underline;" title="Buchung im Kassenbuch ansehen">{{ Anzeige::euro((string) $s->betrag) }}</a>
                                @else
                                    <span style="font-weight: 600;">{{ Anzeige::euro((string) $s->betrag) }}</span>
                                @endif
                                {{ \App\Spenden\Spenden::ARTEN[$s->art] ?? $s->art }}{{ $s->projekt ? ' · '.$s->projekt : '' }}
                                <span style="opacity: .7;">
                                    · {{ $s->storniert_am !== null ? 'storniert' : ($s->bestaetigung ? 'bestätigt '.$s->bestaetigung : 'nicht bestätigt') }}{{ $s->storniert_am === null && $s->gedankt ? ', gedankt' : '' }}
                                </span>
                            </td>
                            <td style="white-space: nowrap;">{{ Darstellung::datum($s->datum) }}</td>
                            <td></td>
                        </tr>
                    @endforeach
                    @if ($spenden['anzahl'] > count($spenden['spenden']))
                        <tr>
                            <td></td>
                            <td colspan="3" style="opacity: .7;">
                                und {{ $spenden['anzahl'] - count($spenden['spenden']) }} ältere in
                                <a href="{{ \App\Filament\Querverweise::nurPartner(\App\Filament\Seiten\Spenden\Spendenliste::class, (int) $this->partner) }}" style="text-decoration: underline;">Spenden › Spenden</a>
                            </td>
                        </tr>
                    @endif
                @endif
                @foreach ($spenden['bestaetigungen'] as $b)
                    <tr>
                        <td style="font-weight: 600;">{{ $loop->first ? 'Zuwendungs­bestätigungen' : '' }}</td>
                        <td>
                            <span style="font-weight: 600;">{{ $b->nummer }}</span> · {{ Anzeige::euro((string) $b->betrag) }}
                            {{ \App\Spenden\Zuwendungsbestaetigungen::ARTEN[$b->art] ?? $b->art }}
                            <x-filament::badge size="sm" style="display: inline-flex;" :color="$b->storniert_am !== null ? 'danger' : ($b->berichtigen ? 'warning' : 'success')">
                                {{ $b->storniert_am !== null ? 'storniert' : ($b->berichtigen ? 'zu berichtigen' : 'gültig') }}
                            </x-filament::badge>
                        </td>
                        <td style="white-space: nowrap;">{{ Darstellung::datum($b->ausgestellt_am) }}</td>
                        <td style="text-align: right; white-space: nowrap;">
                            @if ($b->version_id !== null)
                                <a href="{{ route('filament.verwaltung.dokument.herunterladen', ['version' => $b->version_id]) }}" {{ \App\Filament\Dokumentvorschau::klick((int) $b->dokument_id) }} style="text-decoration: underline; font-size: .8125rem;">PDF</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        @endif
    </table></div>
</x-filament::section>

{{-- Mitgliedskonto (Fachkonzept 7.8): Forderungen, Gutschriften, Zahlungen (7.5), offen, Saldo --}}
@if ($konto !== null && $konto['forderungen'] !== [])
    @include('filament.seiten.partner-mitgliedskonto')
@endif

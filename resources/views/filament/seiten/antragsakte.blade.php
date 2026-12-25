{{--
    Antragsakte (App\Filament\Seiten\Vorstand\Antragsakte, Fachkonzept 13.4 bis 13.7).
    Links der Antrag (Kopf, Version, Rückfragen), rechts Verlauf, Entscheidungen und die internen Notizen.
    Interne Notizen stehen in einem farbig abgesetzten Kasten, damit nichts versehentlich nach außen geht (13.6).
--}}
@php
    use App\Support\Anzeige;
    use App\Antraege\Antragsstatus;
    use App\Filament\Seiten\Vorstand\Antragsakte;

    $dl = 'display: grid; grid-template-columns: max-content 1fr; gap: .15rem 1rem; font-size: .8125rem;';
    $zeit = fn (string $ts): string => \Illuminate\Support\Carbon::parse($ts)->timezone(config('app.timezone'))->format('d.m.Y H:i');
    $aktuell = $versionen[0];
@endphp

<x-filament-panels::page>
    {{-- Wo der Antrag steht und was als Nächstes kommt (Baukasten „Ablauf“) --}}
    {{ $ablauf->ansicht() }}

    @foreach ($hinweise as $hinweis)
        <div style="padding: .5rem .75rem; border-radius: .5rem; border: 1px solid rgb(217 119 6 / .5); background: rgb(254 243 199 / .5); font-size: .8125rem;">
            ⚠ {{ $hinweis }}
        </div>
    @endforeach

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 30rem), 1fr)); gap: 1rem; align-items: start;">
        <div style="display: grid; gap: 1rem;">
            <x-filament::section heading="Antrag">
                <dl style="{{ $dl }}">
                    <dt style="font-weight: 600;">Antragsteller</dt><dd>{{ $antragsteller ?? '–' }}</dd>
                    <dt style="font-weight: 600;">Empfängerart</dt><dd>{{ $empfaengerart }}</dd>
                    <dt style="font-weight: 600;">Antragsbetreuer</dt><dd>{{ $betreuer ?? '–' }}</dd>
                    {{-- Persönlicher Link für den Antragsteller (13.3, 15.3): wann verschickt, wie lange gültig (Abgleich „Daten ohne Anzeige“) --}}
                    @if ($zugang !== null)
                        <dt style="font-weight: 600;">Zugang</dt>
                        <dd>Link verschickt am {{ $zeit($zugang->versendet_am) }}@if ($zugang->versendet_von) von {{ $benutzer[$zugang->versendet_von] ?? \App\Protokoll\Erfassung::name($zugang->versendet_von) }}@endif,
                            {{ strtotime($zugang->gueltig_bis) >= now()->getTimestamp() ? 'gültig bis' : 'abgelaufen am' }} {{ $zeit($zugang->gueltig_bis) }}</dd>
                    @endif
                    <dt style="font-weight: 600;">Status</dt>
                    <dd><x-filament::badge :color="$status->farbe()" style="display: inline-flex;">{{ $status->bezeichnung() }}</x-filament::badge></dd>
                </dl>
            </x-filament::section>

            @if ($anlagen !== [])
                <x-filament::section heading="Dokumente zum Antrag">
                    <ul style="display: grid; gap: .25rem; font-size: .8125rem;">
                        @foreach ($anlagen as $dok)
                            <li>
                                <a href="{{ route('filament.verwaltung.dokument.herunterladen', ['version' => $dok->version_id]) }}" {{ \App\Filament\Dokumentvorschau::klick((int) $dok->id) }} style="text-decoration: underline;">{{ $dok->titel }}</a>
                                <span style="opacity: .7;">({{ $dok->rolle === 'Anlage zu' ? 'Anlage' : 'Angaben des Antragstellers' }})</span>
                            </li>
                        @endforeach
                    </ul>
                </x-filament::section>
            @endif

            <x-filament::section :heading="'Version '.$aktuell->version.($aktuell->version > 1 ? ' (aktuell)' : '')">
                <p style="white-space: pre-line; font-size: .875rem;">{{ $aktuell->beschreibung }}</p>
                <dl style="{{ $dl }} margin-top: .5rem;">
                    <dt style="font-weight: 600;">Beantragt</dt><dd>{{ $aktuell->betrag === null ? '–' : Anzeige::euro($aktuell->betrag) }}</dd>
                    @if ($aktuell->zeitraum_ab)
                        <dt style="font-weight: 600;">Zeitraum</dt>
                        <dd>{{ Antragsakte::datum($aktuell->zeitraum_ab) }} bis {{ $aktuell->zeitraum_bis === null ? 'offen' : Antragsakte::datum($aktuell->zeitraum_bis) }}</dd>
                    @endif
                    @if ($aktuell->zielgruppe)
                        <dt style="font-weight: 600;">Zielgruppe</dt><dd>{{ $aktuell->zielgruppe }}</dd>
                    @endif
                    @if ($aktuell->finanzierungsplan)
                        <dt style="font-weight: 600;">Finanzierung</dt><dd style="white-space: pre-line;">{{ $aktuell->finanzierungsplan }}</dd>
                    @endif
                    <dt style="font-weight: 600;">Eingegangen</dt><dd>{{ Antragsakte::datum($aktuell->eingereicht_am) }}</dd>
                    @if ($aktuell->aenderungsgrund)
                        <dt style="font-weight: 600;">Geändert</dt><dd>{{ $aktuell->aenderungsgrund }}</dd>
                    @endif
                </dl>

                @if (count($versionen) > 1)
                    <table class="fu-tabelle" style="margin-top: .75rem;">
                        <thead><tr>
                            <th>Frühere Version</th><th>Eingang</th>
                            <th>Titel</th><th style="text-align: right;">Betrag</th>
                        </tr></thead>
                        <tbody>
                            @foreach (array_slice($versionen, 1) as $v)
                                <tr style="opacity: .75;">
                                    <td>{{ $v->version }}</td>
                                    <td>{{ Antragsakte::datum($v->eingereicht_am) }}</td>
                                    <td title="{{ $v->beschreibung }}">{{ $v->titel }}</td>
                                    <td style="text-align: right;">{{ $v->betrag === null ? '–' : Anzeige::euro($v->betrag) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </x-filament::section>

            <x-filament::section heading="Rückfragen an den Antragsteller">
                @forelse ($rueckfragen as $r)
                    <div style="{{ $loop->first ? '' : 'border-top: 1px solid rgba(127,127,127,.2); padding-top: .5rem; margin-top: .5rem;' }} font-size: .8125rem;">
                        <div style="display: flex; justify-content: space-between; gap: .5rem; opacity: .7; font-size: .75rem;">
                            <span>{{ Antragsakte::datum($r->gestellt_am) }} · {{ $benutzer[$r->gestellt_von] ?? '' }}</span>
                            @if ($r->antwort === null)
                                <span style="{{ $r->frist !== null && $r->frist < $heute ? 'color: rgb(220 38 38); font-weight: 600;' : '' }}">
                                    Antwort bis {{ $r->frist === null ? '–' : Antragsakte::datum($r->frist) }}
                                </span>
                            @endif
                        </div>
                        <p style="white-space: pre-line; font-weight: 600;">{{ $r->frage }}</p>
                        @if ($r->antwort !== null)
                            <p style="white-space: pre-line; padding-left: .75rem; border-left: 3px solid rgba(127,127,127,.35); margin-top: .25rem;">{{ $r->antwort }}</p>
                            <p style="opacity: .7; font-size: .75rem; padding-left: .75rem;">eingegangen am {{ Antragsakte::datum($r->eingegangen_am) }}{{ $r->ueber_portal ? ' · vom Antragsteller online' : '' }}</p>
                            @if (isset($antwortAnlagen[$r->antwort_id]))
                                <p style="font-size: .75rem; padding-left: .75rem;">Anlagen:
                                    @foreach ($antwortAnlagen[$r->antwort_id] as $anlage)
                                        <a href="{{ route('filament.verwaltung.dokument.herunterladen', ['version' => $anlage->version_id]) }}" {{ \App\Filament\Dokumentvorschau::klick((int) $anlage->id) }} style="text-decoration: underline;">{{ preg_replace('/^Anlage zur Antwort auf eine Rückfrage: /', '', $anlage->titel) }}</a>{{ $loop->last ? '' : ',' }}
                                    @endforeach
                                </p>
                            @endif
                        @else
                            <p style="opacity: .7; font-size: .75rem;">{{ $r->zugestellt
                                ? 'Antwortlink per E-Mail zugestellt am '.$zeit($r->zugang_versendet_am).($r->zugang_gueltig_bis === null ? '' : ', gültig bis '.$zeit($r->zugang_gueltig_bis))
                                : 'Kein Antwortlink: Antwort bitte selbst erfassen' }}</p>
                            {{ ($this->antwortAction)(['rueckfrage' => $r->id]) }}
                        @endif
                    </div>
                @empty
                    <p style="font-size: .8125rem; opacity: .7;">Keine Rückfragen.</p>
                @endforelse
            </x-filament::section>
        </div>

        <div style="display: grid; gap: 1rem;">
            @if ($entscheidungen !== [])
                <x-filament::section heading="Entscheidung">
                    @foreach ($entscheidungen as $e)
                        <dl style="{{ $dl }} {{ $loop->first ? '' : 'border-top: 1px solid rgba(127,127,127,.2); padding-top: .5rem; margin-top: .5rem;' }}">
                            <dt style="font-weight: 600;">Ergebnis</dt>
                            <dd>{{ Antragsstatus::from($e->ergebnis)->bezeichnung() }}{{ $e->betrag === null ? '' : ': '.Anzeige::euro($e->betrag) }} (Version {{ $e->version }}){{ $e->foerderstufe ? ', '.$e->foerderstufe : '' }}</dd>
                            <dt style="font-weight: 600;">Beschluss</dt><dd>{{ $e->beschluss }} vom {{ Antragsakte::datum($e->gefasst_am) }}</dd>
                            @if ($e->auflagen)<dt style="font-weight: 600;">Auflagen</dt><dd style="white-space: pre-line;">{{ $e->auflagen }}</dd>@endif
                            @if ($e->frist_verwendungsnachweis)<dt style="font-weight: 600;">Nachweis bis</dt><dd>{{ Antragsakte::datum($e->frist_verwendungsnachweis) }}</dd>@endif
                            @if ($e->begruendung)<dt style="font-weight: 600;">Begründung</dt><dd style="white-space: pre-line;">{{ $e->begruendung }}</dd>@endif
                        </dl>
                    @endforeach
                </x-filament::section>
            @endif

            @if ($abstimmungen !== [])
                <x-filament::section heading="Abstimmung">
                    @foreach ($abstimmungen as $x)
                        <dl style="{{ $dl }}">
                            <dt style="font-weight: 600;">Gegenstand</dt><dd>{{ $x['abstimmung']->wortlaut }}</dd>
                            <dt style="font-weight: 600;">Verfahren</dt>
                            <dd>{{ \App\Vorstand\Abstimmungen::VERFAHREN[$x['abstimmung']->verfahren] }}, bis {{ Antragsakte::datum($x['abstimmung']->frist) }}
                                {{ $x['abstimmung']->geschlossen ? '(geschlossen)' : '' }}</dd>
                            <dt style="font-weight: 600;">Stand</dt>
                            <dd>{{ $x['stand']['text'] }}@if (! $x['abstimmung']->geschlossen && $x['stand']['offen'] !== []); noch offen: {{ implode(', ', $x['stand']['offen']) }}@endif
                                · <a href="{{ $abstimmungenUrl }}" style="text-decoration: underline;">zu den Abstimmungen</a></dd>
                        </dl>
                    @endforeach
                </x-filament::section>
            @endif

            @if ($nachZusage)
                {{-- 13.7: Auszahlung (ggf. in Raten, mit Zweitfreigabe) und Verwendungsnachweis --}}
                <x-filament::section heading="Auszahlung und Verwendungsnachweis">
                    <dl style="{{ $dl }}">
                        <dt style="font-weight: 600;">Bewilligt</dt><dd>{{ Anzeige::euro($foerdermittel['bewilligt']) }}</dd>
                        <dt style="font-weight: 600;">Ausgezahlt</dt><dd>{{ Anzeige::euro($foerdermittel['ausgezahlt']) }} (freigegeben)</dd>
                        <dt style="font-weight: 600;">Noch offen</dt><dd>{{ Anzeige::euro($foerdermittel['offen']) }}</dd>
                    </dl>
                    @if ($auszahlungen !== [])
                        <table class="fu-tabelle" style="margin-top: .5rem;">
                            <thead><tr>
                                <th>Ausgezahlt am</th><th style="text-align: right;">Betrag</th>
                                <th>Erfasst</th><th>Freigabe</th><th>Überweisung</th>
                            </tr></thead>
                            <tbody>
                                @foreach ($auszahlungen as $z)
                                    <tr style="{{ $z->stand === 'abgelehnt' ? 'opacity: .6; text-decoration: line-through;' : '' }}">
                                        <td title="{{ $z->kommentar }}">{{ Antragsakte::datum($z->ausgezahlt_am) }}{{ $z->kommentar ? ' · '.$z->kommentar : '' }}</td>
                                        <td style="text-align: right;">{{ Anzeige::euro($z->betrag) }}</td>
                                        <td>{{ $benutzer[$z->erfasst_von] ?? '' }}</td>
                                        <td>
                                            @if ($z->stand === 'freizugeben')
                                                @if ((int) $z->erfasst_von !== $userId)
                                                    {{ ($this->freigebenAction)(['auszahlung' => $z->id]) }} {{ ($this->ablehnenAction)(['auszahlung' => $z->id]) }}
                                                @else
                                                    <span style="opacity: .7;">wartet auf zweite Person</span>
                                                @endif
                                            @elseif ($z->stand === 'freigegeben')
                                                {{ $z->ohne_zweitfreigabe ? 'ohne Zweitfreigabe' : ($benutzer[$z->durch] ?? '') }}
                                            @else
                                                abgelehnt: {{ $z->grund }}
                                            @endif
                                            @if ($z->stand !== 'freizugeben')
                                                @include('filament.teile.vermerk', ['text' => \App\Protokoll\Erfassung::vermerk($z->stand === 'abgelehnt' ? 'Abgelehnt' : 'Freigegeben', $z->durch, $z->freigabe_am, $z->grund, uhrzeit: true)])
                                            @endif
                                        </td>
                                        {{-- A9: per Datei (mit Konto) oder von Hand; nach der Freigabe der Kontoumsatz buchen --}}
                                        <td>
                                            {{ $z->bankverbindung_id ? 'Überweisungsdatei' : 'von Hand' }}
                                            @if ($z->buchung_id)
                                                @php($buchungUrl = \App\Filament\Querverweise::buchung((int) $z->buchung_id))
                                                · @if ($buchungUrl)<a href="{{ $buchungUrl }}" style="text-decoration: underline;">gebucht</a>@else gebucht @endif
                                            @elseif ($z->stand === 'freigegeben')
                                                · {{ ($this->buchenAction)(['auszahlung' => $z->id]) }}
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                    @foreach ($nachweise as $n)
                        <div style="font-size: .8125rem; border-top: 1px solid rgba(127,127,127,.2); padding-top: .4rem; margin-top: .4rem;">
                            <div style="opacity: .7; font-size: .75rem;">Verwendungsnachweis eingegangen am {{ Antragsakte::datum($n->eingegangen_am) }} · erfasst von {{ $benutzer[$n->erfasst_von] ?? '' }}</div>
                            <p style="white-space: pre-line;">{{ $n->inhalt }}</p>
                        </div>
                    @endforeach
                    @if ($pruefung)
                        <dl style="{{ $dl }} border-top: 1px solid rgba(127,127,127,.2); padding-top: .4rem; margin-top: .4rem;">
                            <dt style="font-weight: 600;">Geprüft</dt>
                            <dd>{{ Antragsakte::datum($pruefung->geprueft_am) }} von {{ $benutzer[$pruefung->durch] ?? '' }}:
                                {{ \App\Antraege\Verwendungsnachweise::ERGEBNIS[$pruefung->ergebnis] }}{{ $pruefung->rueckforderung ? ' '.Anzeige::euro($pruefung->rueckforderung) : '' }}</dd>
                            @if ($pruefung->bemerkung)<dt style="font-weight: 600;">Bemerkung</dt><dd style="white-space: pre-line;">{{ $pruefung->bemerkung }}</dd>@endif
                        </dl>
                    @endif
                </x-filament::section>
            @endif

            <x-filament::section heading="Verlauf">
                <table class="fu-tabelle">
                    <thead><tr>
                        <th style="width: 8.5rem;">Zeitpunkt</th><th>Status</th>
                        <th>Durch</th><th>Kommentar</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($verlauf as $s)
                            <tr>
                                <td>{{ $zeit($s->zeitpunkt) }}</td>
                                <td>{{ Antragsstatus::from($s->status)->bezeichnung() }}</td>
                                <td>{{ $benutzer[$s->durch] ?? '–' }}</td>
                                <td>{{ $s->kommentar ?? '' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </x-filament::section>

            {{-- Intern: optisch klar getrennt (13.6) --}}
            <div style="border: 1px dashed rgb(217 119 6 / .7); border-radius: .75rem; padding: .75rem; background: rgb(254 243 199 / .25);">
                <div style="font-weight: 600; font-size: .875rem; margin-bottom: .25rem;">🔒 Interne Notizen (nie für den Antragsteller)</div>
                @forelse ($notizen as $n)
                    <div style="font-size: .8125rem; {{ $loop->first ? '' : 'border-top: 1px solid rgba(127,127,127,.2); padding-top: .4rem; margin-top: .4rem;' }}">
                        <div style="opacity: .7; font-size: .75rem;">{{ $zeit($n->angelegt_am) }} · {{ $benutzer[$n->autor] ?? '' }}</div>
                        <p style="white-space: pre-line;">{{ $n->text }}</p>
                    </div>
                @empty
                    <p style="font-size: .8125rem; opacity: .7;">Noch keine Notizen.</p>
                @endforelse
            </div>
        </div>
    </div>
</x-filament-panels::page>

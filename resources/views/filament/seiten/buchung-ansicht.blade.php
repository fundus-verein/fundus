{{--
    Eine Buchung mit allem, was dazugehört (Fenster „Ansehen“ im Reiter Kassenbuch, Fachkonzept 10.7, 10.8).
    Erwartet: $auskunft (Buchungen::auskunft), $zeile (Buchung::liste, für Betrag und Belegsumme),
    $sphaeren (Schlüssel => Bezeichnung), $kategorien (ID => Bezeichnung), $belege (Belege::zurBuchung),
    $partner (ID => Name am Buchungsdatum), $anlagen (Dokumente::anlagenZurBuchung: angehängte Dokumente,
    die kein Beleg sind), $verlauf (Buchungen::verlauf), $gleicheDateien (Dokumente::gleicheDateien zu den Belegen),
    $zahlungsstand (Kontoumsatz-ID => Zahlungseingaenge::stand, nur Eingänge und nur mit Recht „Mitglieder sehen“),
    $action (das Fenster, für die Knöpfe; null = nur Anzeige).

    Aufbau für 1366×768 ohne Scrollen (23.11.2026): Kopf mit Knopfleiste, darunter zwei Spalten
    (links Geldfluss: Umsätze und Zeilen, rechts Nachweise: Belege mit Summe und Anlagen), dichte Tabellen.
    Die Änderungen stehen in einem zweiten Reiter. Kontoumsatz, Belege und Dokumente öffnen sich als Fenster über
    diesem, Storno und stornierte Buchung im selben Fenster (24.11.2026: nachvollziehen, ohne die Seite zu
    verlassen). Ohne $action und für den Partner bleiben es Links (Querverweise), nur wenn die Person die Zielseite
    öffnen darf.
--}}
@php
    use App\Filament\Querverweise;
    use App\Kassenbuch\Belege;
    use App\Kassenbuch\Betrag;
    use App\Support\Anzeige;

    // Eine Aktion des Fensters mit Argumenten; ausgeblendete (z. B. „Stornieren“ vor dem Festschreiben) gar nicht
    $knopf = function (string $name, array $argumente = []) use ($action) {
        $knopf = $action?->getModalAction($name)?->__invoke($argumente);

        return $knopf?->isVisible() ? $knopf : null;
    };
@endphp

<style>
    .fu-buchung { font-size: .8125rem; line-height: 1.25rem; }
    .fu-buchung h3 { font-weight: 600; margin: .5rem 0 .125rem; }
    .fu-buchung table { width: 100%; border-collapse: collapse; }
    .fu-buchung th { text-align: left; padding: .125rem .375rem; border-bottom: 1px solid rgb(0 0 0 / .1); font-weight: 600; white-space: nowrap; }
    .fu-buchung td { padding: .125rem .375rem; border-bottom: 1px solid rgb(0 0 0 / .05); vertical-align: top; }
    .fu-buchung .zahl { text-align: right; white-space: nowrap; }
    .fu-buchung .knapp { max-width: 14rem; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .fu-buchung .leise { opacity: .7; }
    .fu-buchung a.verweis { text-decoration: underline; }
    .fu-buchung .spalten { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 1.25rem; }
    @media (max-width: 1023px) { .fu-buchung .spalten { grid-template-columns: minmax(0, 1fr); } }
    .fu-buchung h3.kopf { display: flex; justify-content: space-between; align-items: center; gap: .5rem; }
    .fu-buchung .leiste { display: flex; flex-wrap: wrap; align-items: center; gap: .375rem; }
    .fu-buchung .hinweis { color: var(--warning-600); font-weight: 600; }
    .fu-buchung tfoot td { border-bottom: 0; font-weight: 600; }
</style>

@if ($auskunft === null)
    <p>Diese Buchung gibt es nicht mehr.</p>
@else
    @php $b = $auskunft['buchung']; @endphp
    <div class="fu-buchung" x-data="{ reiter: 'buchung' }">
        {{-- Kopf: worum es geht, links; Blättern in der Liste rechts --}}
        <div style="display: flex; justify-content: space-between; align-items: center; gap: .75rem;">
            <p>
                {{ date('d.m.Y', strtotime($b->buchungsdatum)) }} · {{ $b->buchungsart }} · <strong>{{ $b->buchungstext }}</strong>
                @if ($zeile?->betrag !== null)
                    · <strong>{{ Anzeige::euro($zeile->betrag) }}</strong>
                @endif
                · {{ $b->status }}
                @if ($b->festgeschrieben_am !== null)
                    am {{ date('d.m.Y', strtotime($b->festgeschrieben_am)) }}
                    {{-- Wer festgeschrieben hat (GoBD, 10.8); bisher nur gespeichert (Abgleich „Daten ohne Anzeige“) --}}
                    @if (($b->festgeschrieben_von ?? null) !== null)
                        von {{ \App\Protokoll\Erfassung::name($b->festgeschrieben_von) }}
                    @else
                        {{-- Ohne Person nur aus der Automatik am Ende der Frist (Buchungen::festschreibenNachFrist) --}}
                        automatisch nach Frist
                    @endif
                @endif
                {{-- Aus der Nacherfassung (10.9): unter welcher Belegnummer der Beleg im alten Ordner liegt --}}
                @if (filled($b->nacherfasst_belegnummer ?? null))
                    · nacherfasst, Beleg-Nr. {{ $b->nacherfasst_belegnummer }}
                @endif
            </p>
            @if ($action !== null)
                <div class="leiste" style="flex-shrink: 0;">{{ $knopf('vorige') }}{{ $knopf('naechste') }}</div>
            @endif
        </div>

        {{-- Storno und stornierte Buchung verweisen aufeinander (10.8) --}}
        @foreach ([['Storno zu Nr. ', $b->storno_von ?? null], ['Storniert durch Nr. ', $auskunft['storniert_durch'] ?? null]] as [$text, $nr])
            @if ($nr !== null)
                <p style="color: var(--danger-600);">
                    {{-- Im selben Fenster zur anderen Buchung (24.11.2026); ohne Fenster als Sprung --}}
                    @if ($wechseln = $knopf('stornoWechseln', ['buchung' => (int) $nr]))
                        {{ $wechseln }}
                    @elseif ($url = Querverweise::buchung((int) $nr))
                        <a href="{{ $url }}" class="verweis">{{ $text.$nr }}</a>
                    @else
                        {{ $text.$nr }}
                    @endif
                </p>
            @endif
        @endforeach

        {{-- Informationen zur Buchung (10.7, 24.11.2026): Notiz, auch nach dem Festschreiben änderbar --}}
        @if (($b->beschreibung ?? null) !== null || $knopf('beschreiben') !== null)
            <div class="leiste" style="margin-top: .375rem; align-items: baseline;">
                <span class="leise">Informationen zur Buchung:</span>
                <span style="white-space: pre-line;">{{ $b->beschreibung ?? '–' }}</span>
                {{ $knopf('beschreiben') }}
            </div>
        @endif

        {{-- Aktionen an der ganzen Buchung (23.11.2026); jeder Knopf zeigt sich nur, wo er passt. Was Belege und
             Dokumente betrifft, steht seit dem 27.11.2026 in deren Überschrift (Entwurf B „Aktionen dort, wo sie wirken“). --}}
        @if ($action !== null)
            <div class="leiste" style="margin-top: .5rem;">
                @foreach (['festschreiben', 'festschreibenWeiter', 'korrigieren', 'zeilen', 'verwerfen', 'stornieren'] as $name)
                    {{ $knopf($name) }}
                @endforeach
            </div>
        @endif

        <x-filament::tabs style="justify-content: flex-start; margin: .5rem 0 0; padding: .125rem;">
            <x-filament::tabs.item alpine-active="reiter === 'buchung'" x-on:click="reiter = 'buchung'">Buchung</x-filament::tabs.item>
            <x-filament::tabs.item alpine-active="reiter === 'verlauf'" x-on:click="reiter = 'verlauf'" :badge="count($verlauf)" badge-color="gray">Änderungen</x-filament::tabs.item>
        </x-filament::tabs>

        <div x-show="reiter === 'buchung'" class="spalten">
            {{-- Links: der Geldfluss --}}
            <div>
                @if ($auskunft['kontoumsaetze'] !== [])
                    <h3>Kontoumsätze</h3>
                    <table>
                        <thead><tr><th>Tag</th><th>Gegenpartei</th><th>Verwendungszweck</th><th class="zahl">Betrag</th><th>Auszug</th></tr></thead>
                        <tbody>
                            @foreach ($auskunft['kontoumsaetze'] as $u)
                                <tr>
                                    {{-- Umsatz und Auszug als Fenster über der Buchung (24.11.2026); ohne Fenster als Sprung --}}
                                    <td style="white-space: nowrap;">
                                        @if ($fenster = $knopf('umsatzAnsehen', ['umsatz' => (int) $u->id]))
                                            {{ $fenster }}
                                        @elseif ($url = Querverweise::kontoumsatz((int) $u->id))
                                            <a href="{{ $url }}" class="verweis">{{ date('d.m.Y', strtotime($u->buchungstag)) }}</a>
                                        @else
                                            {{ date('d.m.Y', strtotime($u->buchungstag)) }}
                                        @endif
                                    </td>
                                    <td class="knapp" title="{{ $u->gegenpartei_name }}">{{ $u->gegenpartei_name ?? '–' }}</td>
                                    <td class="knapp" title="{{ $u->verwendungszweck }}">{{ $u->verwendungszweck ?? '–' }}</td>
                                    <td class="zahl">{{ Anzeige::euro($u->betrag) }}</td>
                                    {{-- Zurück zur Datei der Bank (camt), aus der der Umsatz eingelesen wurde (23.11.2026) --}}
                                    <td>
                                        @if ($u->kontoauszug_id !== null && ($fenster = $knopf('umsatzAnsehen', ['umsatz' => (int) $u->id, 'text' => 'ansehen'])))
                                            {{ $fenster }}
                                        @elseif ($auszug = Querverweise::auszugZumUmsatz((int) $u->id))
                                            <a href="{{ $auszug }}" class="verweis">ansehen</a>
                                        @else
                                            –
                                        @endif
                                    </td>
                                </tr>
                                {{-- Eingang: wem er zugeordnet ist und was noch offen ist, mit „Beitrag zuordnen“ (27.11.2026) --}}
                                {{-- Nicht jeder Eingang ist ein Beitrag (Kuchenverkauf, Spende): ohne Zuordnung nur der Link, kein Hinweis --}}
                                {{-- „Spende erfassen“, solange zu einer Einnahme der Buchung noch keine Spende existiert (28.11.2026) --}}
                                @php
                                    $stand = $zahlungsstand[(int) $u->id] ?? null;
                                    $zuordnen = $stand === null ? null : $knopf('beitragZuordnen', ['umsatz' => (int) $u->id]);
                                    $spende = $knopf('spendeErfassen', ['umsatz' => (int) $u->id]);
                                @endphp
                                @if (($stand !== null && ($stand['texte'] !== [] || $zuordnen !== null)) || $spende !== null)
                                    <tr>
                                        <td></td>
                                        <td colspan="4" class="leise">
                                            @foreach ($stand['texte'] ?? [] as $text)
                                                {{ $text }} ·
                                            @endforeach
                                            @if ($stand !== null && $stand['texte'] !== [] && Betrag::cent($stand['rest']) > 0)
                                                {{ Anzeige::euro($stand['rest']) }} nicht zugeordnet
                                            @elseif ($stand !== null && $stand['texte'] !== [])
                                                ganz zugeordnet
                                            @endif
                                            {{ $zuordnen }}
                                            @if ($zuordnen !== null && $spende !== null) · @endif
                                            {{ $spende }}
                                        </td>
                                    </tr>
                                @endif
                            @endforeach
                        </tbody>
                    </table>
                @endif

                @if ($auskunft['zeilen'] !== [])
                    <h3>Buchungszeilen</h3>
                    <table>
                        <thead><tr>
                            <th>Kategorie</th><th>Sphäre</th><th>Text</th>
                            @if ($partner !== [])<th>Partner</th>@endif
                            <th class="zahl">Betrag</th>
                        </tr></thead>
                        <tbody>
                            @foreach ($auskunft['zeilen'] as $z)
                                <tr>
                                    {{-- Prüfpfad vorwärts (10.14): alle Zeilen dieser Kategorie, Sphäre und Seite im Geschäftsjahr; ihre Summe steht so im Bericht --}}
                                    <td>
                                        @if ($url = Querverweise::buchungszeilen((int) $auskunft['buchung']->geschaeftsjahr_id, [(string) $z->sphaere],
                                                (($auskunft['buchung']->buchungsart === 'Storno' ? -1 : 1) * (float) $z->betrag) > 0 ? 'einnahme' : 'ausgabe',
                                                [(int) $z->buchungskategorie_id]))
                                            <a href="{{ $url }}" class="verweis" title="Alle Buchungszeilen dieser Kategorie und Sphäre im Geschäftsjahr, mit Summe wie im Bericht">{{ $kategorien[$z->buchungskategorie_id] ?? '?' }}</a>
                                        @else
                                            {{ $kategorien[$z->buchungskategorie_id] ?? '?' }}
                                        @endif
                                    </td>
                                    <td>{{ $sphaeren[$z->sphaere] ?? $z->sphaere }}</td>
                                    <td>{{ $z->text ?? '' }}</td>
                                    @if ($partner !== [])
                                        <td>
                                            @if ($z->partner_id === null)
                                                –
                                            @elseif ($url = Querverweise::partner((int) $z->partner_id))
                                                <a href="{{ $url }}" class="verweis">{{ $partner[$z->partner_id] ?? 'Partner '.$z->partner_id }}</a>
                                            @else
                                                {{ $partner[$z->partner_id] ?? 'Partner '.$z->partner_id }}
                                            @endif
                                        </td>
                                    @endif
                                    <td class="zahl">{{ Anzeige::euro($z->betrag) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <p class="leise" style="margin-top: .5rem;">Ohne Zeilen: Ein Geldtransfer ist weder Einnahme noch Ausgabe.</p>
                @endif
            </div>

            {{-- Rechts: die Nachweise --}}
            <div>
                <h3 class="kopf">
                    <span>Belege</span>
                    @if ($action !== null)
                        <span class="leiste">@foreach (['beleg', 'hochladen', 'eigenbeleg'] as $name){{ $knopf($name) }}@endforeach</span>
                    @endif
                </h3>
                @if ($belege === [])
                    <p class="leise">Noch kein Beleg. Ohne Beleg lässt sich die Buchung nicht festschreiben.</p>
                @else
                    <table>
                        <thead><tr>
                            <th>Nr.</th><th>Art</th><th>Datum</th><th>Aussteller</th><th>Ablage</th><th class="zahl">Betrag</th>
                            @if ($action !== null)<th></th>@endif
                        </tr></thead>
                        <tbody>
                            @foreach ($belege as $g)
                                <tr>
                                    {{-- Mit Datei: Vorschau als Fenster über der Buchung (24.11.2026); Papierbeleg: Sprung zur Belegliste --}}
                                    <td style="white-space: nowrap;">
                                        @if ($g->version_id !== null && ($fenster = $knopf('dokumentAnsehen', ['dokument' => (int) $g->dokument_id, 'text' => $g->belegnummer])))
                                            {{ $fenster }}
                                        @elseif ($url = Querverweise::beleg((int) $g->id))
                                            <a href="{{ $url }}" class="verweis">{{ $g->belegnummer }}</a>
                                        @else
                                            {{ $g->belegnummer }}
                                        @endif
                                    </td>
                                    <td>
                                        {{ $g->art }}
                                        @if ($g->storniert_am !== null)
                                            (storniert)
                                        @elseif (! Belege::gueltig($g))
                                            <span class="hinweis">(Bestätigung fehlt)</span> {{ $knopf('eigenbelegBestaetigen', ['beleg' => $g->id]) }}
                                        @endif
                                        {{-- Byte-gleiche Datei wie ein anderes Dokument (gleicher SHA-256, 24.11.2026) --}}
                                        @if (($gleich = $gleicheDateien[(int) $g->dokument_id] ?? []) !== [])
                                            <br><span class="hinweis" title="Gleicher Fingerabdruck (SHA-256): dieselbe Datei, nicht nur gleich aussehend.">⚠ gleiche Datei wie {{ \App\Dokumente\Dokumente::nennen($gleich) }}</span>
                                        @endif
                                        {{-- Hängt an mehreren Buchungen, z. B. ein Kontoauszug: zählt nicht zur Summe --}}
                                        @if ((int) $g->buchungen > 1)
                                            <span class="leise" title="Hängt an {{ $g->buchungen }} Buchungen und zählt darum nicht zur Belegsumme.">· Sammelbeleg</span>
                                        @endif
                                    </td>
                                    <td>{{ date('d.m.Y', strtotime($g->belegdatum)) }}</td>
                                    <td class="knapp" title="{{ $g->aussteller }}">{{ $g->aussteller ?? '–' }}</td>
                                    <td>
                                        @if ($g->version_id !== null && ($fenster = $knopf('dokumentAnsehen', ['dokument' => (int) $g->dokument_id, 'text' => 'Datei'])))
                                            {{ $fenster }}
                                        @elseif ($g->version_id !== null)
                                            <a href="{{ route('filament.verwaltung.dokument.herunterladen', ['version' => $g->version_id]) }}" target="_blank" rel="noopener" class="verweis">Datei</a>
                                        @endif
                                        {{ $g->ablageort ?? '' }}
                                    </td>
                                    <td class="zahl">{{ Anzeige::euro($g->betrag) }}</td>
                                    @if ($action !== null)
                                        <td style="width: 1.5rem;">{{ $knopf('belegLoesen', ['beleg' => $g->id]) }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                        {{-- Summe der Belege, die allein an dieser Buchung hängen, gegen den Buchungsbetrag (23.11.2026) --}}
                        @if ($zeile?->belegbetrag !== null)
                            <tfoot>
                                <tr>
                                    <td colspan="5">Summe der Belege{{ collect($belege)->contains(fn ($g) => (int) $g->buchungen > 1) ? ' ohne Sammelbelege' : '' }}</td>
                                    <td class="zahl">{{ Anzeige::euro($zeile->belegbetrag) }}</td>
                                    @if ($action !== null)<td></td>@endif
                                </tr>
                                @if (($abweichung = $zeile->belegabweichung()) !== null)
                                    <tr><td colspan="{{ $action !== null ? 7 : 6 }}" class="hinweis" style="font-weight: 600;">⚠ {{ $abweichung }}</td></tr>
                                @endif
                            </tfoot>
                        @endif
                    </table>
                @endif

                {{-- Dokumente als Anlage, ohne Beleg zu sein (11.7, 23.11.2026): zählen nicht fürs Festschreiben --}}
                @if ($anlagen !== [] || $knopf('anhaengen') !== null)
                    <h3 class="kopf"><span>Weitere Dokumente</span>{{ $knopf('anhaengen') }}</h3>
                @endif
                @if ($anlagen !== [])
                    <table>
                        <thead><tr>
                            <th>Titel</th><th>Klasse</th><th>Bezug</th><th>Datei</th>
                            @if ($action !== null)<th></th>@endif
                        </tr></thead>
                        <tbody>
                            @foreach ($anlagen as $d)
                                <tr>
                                    <td>
                                        @if ($d->version_id !== null && ($fenster = $knopf('dokumentAnsehen', ['dokument' => (int) $d->id, 'text' => $d->titel])))
                                            {{ $fenster }}
                                        @elseif ($url = Querverweise::dokument((int) $d->id))
                                            <a href="{{ $url }}" class="verweis">{{ $d->titel }}</a>
                                        @else
                                            {{ $d->titel }}
                                        @endif
                                    </td>
                                    <td>{{ $d->art ?? '–' }}</td>
                                    <td>{{ $d->rolle }}</td>
                                    <td>
                                        @if ($d->version_id !== null && ($fenster = $knopf('dokumentAnsehen', ['dokument' => (int) $d->id, 'text' => 'Datei'])))
                                            {{ $fenster }}
                                        @elseif ($d->version_id !== null)
                                            <a href="{{ route('filament.verwaltung.dokument.herunterladen', ['version' => $d->version_id]) }}" target="_blank" rel="noopener" class="verweis">Datei</a>
                                        @endif
                                    </td>
                                    @if ($action !== null)
                                        <td style="width: 1.5rem;">{{ $knopf('anlageEntfernen', ['bezug' => $d->bezug_id]) }}</td>
                                    @endif
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </div>
        </div>

        {{-- Änderungen aus dem Protokoll: wer wann was getan hat (5.3, 10.8) --}}
        <div x-show="reiter === 'verlauf'" x-cloak>
            <table style="margin-top: .5rem;">
                <thead><tr><th>Zeitpunkt</th><th>Wer</th><th>Vorgang</th><th>Art</th><th>Begründung</th></tr></thead>
                <tbody>
                    @forelse ($verlauf as $v)
                        <tr>
                            <td style="white-space: nowrap;">{{ Anzeige::zeitpunkt($v->zeitpunkt) }}</td>
                            <td>{{ $v->wer ?? 'System' }}</td>
                            <td>{{ $v->vorgang ?? '–' }}</td>
                            <td>{{ $v->aenderungsart ?? 'technisch' }}</td>
                            <td>{{ $v->kommentar ?? '' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="leise">Keine Einträge.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endif

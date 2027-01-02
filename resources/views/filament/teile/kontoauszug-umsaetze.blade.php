{{--
    Umsätze eingelesener Kontoauszüge (camt) eines Dokuments, statt der XML-Datei (Fachkonzept 11.7, 10.7), oder unter
    einer PDF die Umsätze ihres Zeitraums.
    Erwartet: $auszuege (App\Kassenbuch\Kontoauszugansicht::zumDokument()), $hoehe (CSS für die Höhe),
    optional $markiert (ID eines Umsatzes, der hervorgehoben und ins Bild gerollt wird).
    Gebraucht im Dialog „Ansehen“, beim Lesen wie beim Einordnen, und im Fenster „Kontoumsatz“ über einer Buchung.
--}}
@php
    use App\Filament\Querverweise;
    use App\Support\Anzeige;

@endphp
<div style="{{ $hoehe }} overflow-y: auto;">
    @foreach ($auszuege as $a)
        <div style="display: flex; gap: .75rem; align-items: baseline; margin: {{ $loop->first ? '0' : '.75rem' }} 0 .25rem;">
            <strong>{{ $a['geldkonto'] }} · {{ Anzeige::datum($a['von']) }}@if ($a['von'] !== $a['bis'])–{{ Anzeige::datum($a['bis']) }}@endif
                @if ($a['auszugsnummer']) · Auszug Nr. {{ $a['auszugsnummer'] }} @endif</strong>
            @if ($a['anfangssaldo'] !== null && $a['endsaldo'] !== null)
                <span style="opacity: .7;">Saldo {{ Anzeige::euro($a['anfangssaldo']) }} → {{ Anzeige::euro($a['endsaldo']) }}</span>
            @elseif ($a['endsaldo'] !== null)
                <span style="opacity: .7;">Endsaldo {{ Anzeige::euro($a['endsaldo']) }}</span>
            @endif
            @if ($link = Querverweise::umsaetzeZumAuszug($a['geldkonto_id'], $a['von'], $a['bis']))
                <a href="{{ $link }}" style="margin-left: auto; color: var(--primary-600); text-decoration: underline; white-space: nowrap;">In den Kontoumsätzen zeigen</a>
            @endif
        </div>
        @if ($a['umsaetze'] === [])
            <p style="opacity: .7;">Zu diesem Zeitraum gibt es noch keine Kontoumsätze. Sie kommen aus der camt-Datei oder dem Bankabruf.</p>
            @continue
        @endif
        <table class="fu-tabelle">
            <thead><tr>
                <th>Tag</th><th style="text-align: right;">Betrag</th>
                <th>Gegenpartei</th><th>Verwendungszweck</th><th>Stand</th>
            </tr></thead>
            <tbody>
                @foreach ($a['umsaetze'] as $u)
                    @if ((int) $u->id === (int) ($markiert ?? 0))
                        {{-- Der Umsatz, um den es geht (Fenster „Kontoumsatz“, 24.11.2026) --}}
                        <tr style="background: color-mix(in srgb, var(--primary-500) 15%, transparent); font-weight: 600;"
                            x-init="$nextTick(() => $el.scrollIntoView({ block: 'nearest' }))">
                    @else
                        <tr>
                    @endif
                        <td style="white-space: nowrap;">{{ Anzeige::datum($u->buchungstag) }}</td>
                        <td style="text-align: right; white-space: nowrap; color: {{ str_starts_with($u->betrag, '-') ? 'var(--danger-600)' : 'var(--success-600)' }};">{{ Anzeige::euro($u->betrag) }}</td>
                        <td>{{ $u->gegenpartei_name ?? '–' }}</td>
                        <td title="{{ $u->verwendungszweck }}">{{ mb_strimwidth((string) $u->verwendungszweck, 0, 50, '…') }}</td>
                        <td style="white-space: nowrap;">
                            @if ($u->buchung_id !== null && ($zurBuchung = Querverweise::buchung($u->buchung_id)))
                                <a href="{{ $zurBuchung }}" style="color: var(--primary-600); text-decoration: underline;">gebucht (Nr. {{ $u->buchung_id }})</a>
                            @elseif ($u->buchung_id !== null)
                                gebucht (Nr. {{ $u->buchung_id }})
                            @else
                                <span style="color: var(--warning-600);">offen</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endforeach
</div>

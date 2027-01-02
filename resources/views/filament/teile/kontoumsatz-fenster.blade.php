{{--
    Fenster „Kontoumsatz“ über dem Buchungsfenster (Fachkonzept 10.7, 24.11.2026). Oben alles, was die Bank zum Umsatz geliefert hat (Momentaufnahme, G6), darunter der
    eingelesene Auszug mit allen Umsätzen, der eigene hervorgehoben. „Schließen“ führt zurück zur Buchung.
    Erwartet: $fenster (App\Kassenbuch\Kontoauszugansicht::zumUmsatz() oder null).
    Höhe so, dass das Fenster auf 1366×768 nicht scrollt; die Umsatztabelle scrollt in sich.
--}}
@php
    use App\Filament\Querverweise;
    use App\Lastschrift\Ruecklastschriften;
    use App\Support\Anzeige;
@endphp

<style>
    .fu-umsatz { font-size: .8125rem; line-height: 1.25rem; }
    .fu-umsatz dl { display: grid; grid-template-columns: max-content minmax(0, 1fr) max-content minmax(0, 1fr); gap: .125rem .75rem; margin: 0 0 .5rem; }
    @media (max-width: 1023px) { .fu-umsatz dl { grid-template-columns: max-content minmax(0, 1fr); } }
    .fu-umsatz dt { opacity: .7; white-space: nowrap; }
    .fu-umsatz dd { margin: 0; overflow-wrap: anywhere; }
</style>

@if ($fenster === null)
    <p>Diesen Umsatz gibt es nicht mehr.</p>
@else
    @php
        $u = $fenster['umsatz'];
        $grund = $u->rueckgabegrund === null ? null
            : $u->rueckgabegrund.(isset(Ruecklastschriften::GRUENDE[$u->rueckgabegrund]) ? ' ('.Ruecklastschriften::GRUENDE[$u->rueckgabegrund][0].')' : '');
    @endphp
    <div class="fu-umsatz">
        <dl>
            <dt>Konto</dt><dd>{{ $u->geldkonto ?? 'Konto '.$u->geldkonto_id }}</dd>
            <dt>Betrag</dt>
            <dd><strong style="color: {{ str_starts_with($u->betrag, '-') ? 'var(--danger-600)' : 'var(--success-600)' }};">{{ Anzeige::euro($u->betrag) }}</strong></dd>
            <dt>Buchungstag</dt><dd>{{ Anzeige::datum($u->buchungstag) }}</dd>
            <dt>Wertstellung</dt><dd>{{ $u->wertstellung !== null ? Anzeige::datum($u->wertstellung) : '–' }}</dd>
            <dt>Gegenpartei</dt><dd>{{ $u->gegenpartei_name ?? '–' }}</dd>
            <dt>IBAN</dt><dd>{{ $u->gegenpartei_iban ?? '–' }}</dd>
            <dt>Verwendungszweck</dt><dd style="grid-column: span 3; white-space: pre-line;">{{ $u->verwendungszweck ?? '–' }}</dd>
            <dt>Bankreferenz</dt><dd>{{ $u->bankreferenz ?? '–' }}</dd>
            <dt>Ende-zu-Ende-Referenz</dt><dd>{{ $u->ende_zu_ende_referenz ?? '–' }}</dd>
            <dt>Herkunft</dt><dd>{{ $u->herkunft === 'Import' ? 'eingelesen aus Kontoauszug' : 'von Hand erfasst' }}</dd>
            @if ($fenster['pdfs'] !== [])
                <dt>Auszug der Bank</dt>
                <dd>
                    @foreach ($fenster['pdfs'] as $pdf)
                        @if ($link = Querverweise::dokument((int) $pdf->dokument_id))
                            <a href="{{ $link }}" style="color: var(--primary-600); text-decoration: underline;">Nr. {{ $pdf->auszugsnummer }}/{{ $pdf->auszugsjahr }} (PDF)</a>
                        @else
                            Nr. {{ $pdf->auszugsnummer }}/{{ $pdf->auszugsjahr }} (PDF)
                        @endif
                    @endforeach
                </dd>
            @endif
            @if ($grund !== null)
                <dt>Rückgabegrund</dt><dd style="color: var(--danger-600);">{{ $grund }}</dd>
            @endif
        </dl>

        @if ($fenster['auszuege'] !== [])
            @include('filament.teile.kontoauszug-umsaetze', [
                'auszuege' => $fenster['auszuege'],
                'markiert' => $u->id,
                'hoehe' => 'max-height: calc(100vh - 24rem); min-height: 8rem;',
            ])
        @elseif ($u->herkunft !== 'Import')
            <p style="opacity: .7;">Von Hand erfasst, darum ohne Kontoauszug der Bank.</p>
        @endif
    </div>
@endif

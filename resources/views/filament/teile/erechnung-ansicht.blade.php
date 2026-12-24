{{--
    Eine E-Rechnung (XRechnung, ZUGFeRD/Factur-X als XML) lesbar statt nur des Hinweises „keine Vorschau“ (Fachkonzept 10.6.1,
    11.7; 4.12.2026). Die XML bleibt das Original; was hier steht, liest App\Kassenbuch\Erkennung\Erechnung bei jedem
    Öffnen frisch daraus, wie die Belegerkennung. Erwartet: $rechnung (Erechnung), $hoehe (CSS für die Höhe).
--}}
@php
    use App\Support\Anzeige;

    $f = $rechnung->felder;
    $angaben = array_filter([
        'Aussteller' => $f['aussteller'],
        'USt-IdNr.' => $f['ust_id'],
        'Rechnungsnummer' => $f['rechnungsnummer'],
        'Rechnungsdatum' => $f['belegdatum'] !== null ? Anzeige::datum($f['belegdatum']) : null,
        'Fällig am' => $f['faellig_am'] !== null ? Anzeige::datum($f['faellig_am']) : null,
        'IBAN' => $f['iban'],
        'Verwendungszweck' => $f['zahlungsreferenz'],
    ], fn (?string $w): bool => $w !== null);
@endphp
<div style="{{ $hoehe }} overflow-y: auto; font-size: .875rem; border: 1px solid rgb(0 0 0 / .1); border-radius: .5rem; padding: .75rem;">
    <p style="font-weight: 600; margin-bottom: .5rem;">
        {{ $rechnung->gutschrift ? 'Gutschrift' : 'Rechnung' }} als E-Rechnung ({{ $rechnung->syntax === 'ubl' ? 'XRechnung UBL' : 'ZUGFeRD / Factur-X CII' }})
    </p>
    <dl style="display: grid; grid-template-columns: max-content 1fr; gap: .15rem 1rem; margin-bottom: .75rem;">
        @foreach ($angaben as $name => $wert)
            <dt style="opacity: .7;">{{ $name }}</dt><dd style="overflow-wrap: anywhere;">{{ $wert }}</dd>
        @endforeach
    </dl>
    @if ($rechnung->positionen !== [])
        <table class="fu-tabelle" style="margin-bottom: .75rem;">
            <thead><tr>
                <th>Position</th><th style="text-align: right;">Menge</th><th style="text-align: right;">Netto</th>
            </tr></thead>
            <tbody>
                @foreach ($rechnung->positionen as $p)
                    <tr>
                        <td>{{ $p['bezeichnung'] !== '' ? $p['bezeichnung'] : '–' }}</td>
                        <td style="text-align: right; white-space: nowrap;">{{ $p['menge'] ?? '' }} {{ $p['einheit'] ?? '' }}</td>
                        <td style="text-align: right; white-space: nowrap;">{{ $p['betrag'] !== null ? Anzeige::euro($p['betrag']) : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
    <table style="margin-left: auto; border-collapse: collapse;">
        @foreach (['netto' => 'Netto', 'steuer' => 'Umsatzsteuer', 'brutto' => 'Brutto'] as $feld => $name)
            @if ($rechnung->summen[$feld] !== null)
                <tr><td style="padding: .1rem .75rem; opacity: .7;">{{ $name }}</td>
                    <td style="padding: .1rem 0; text-align: right; {{ $feld === 'brutto' ? 'font-weight: 600;' : '' }}">{{ Anzeige::euro($rechnung->summen[$feld]) }}</td></tr>
            @endif
        @endforeach
        @if ($f['betrag'] !== null && $f['betrag'] !== $rechnung->summen['brutto'])
            <tr><td style="padding: .1rem .75rem; opacity: .7;">Zu zahlen</td><td style="padding: .1rem 0; text-align: right; font-weight: 600;">{{ Anzeige::euro($f['betrag']) }}</td></tr>
        @endif
    </table>
    @foreach ($rechnung->hinweise as $h)
        <p style="margin-top: .5rem; color: var(--warning-600);">⚠ {{ $h }}</p>
    @endforeach
</div>

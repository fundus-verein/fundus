{{--
    Fenster „Bezahlen“ an einem Beleg (Fachkonzept 10.6.2, 2.12.2026): links der GiroCode für die Banking-App, rechts
    dieselben Angaben zum Abtippen. Warnungen stehen oben, rot, über dem Code; eine Sperre ersetzt den Code.
    Erwartet: $zahlung (App\Kassenbuch\Rechnungszahlung::fuerBeleg()).
    Kein Scrollen auf 1366×768: Code 200 px, Angaben daneben; unter 640 px untereinander.
--}}
@php
    use App\Rechnungen\Girocodeerzeugung;
    use App\Support\Anzeige;
@endphp

<style>
    .fu-giro { font-size: .875rem; line-height: 1.35rem; }
    .fu-giro-warnung { color: var(--danger-600); font-weight: 600; margin: 0 0 .5rem; }
    .fu-giro-sperre { color: var(--danger-600); font-weight: 600; }
    .fu-giro-inhalt { display: flex; gap: 1.25rem; align-items: flex-start; flex-wrap: wrap; }
    .fu-giro-code { width: 200px; height: 200px; flex: none; background: #fff; padding: 4px; border-radius: .25rem; }
    .fu-giro-code svg { width: 100%; height: 100%; }
    .fu-giro dl { display: grid; grid-template-columns: max-content minmax(0, 1fr); gap: .25rem .75rem; margin: 0; flex: 1 1 16rem; }
    .fu-giro dt { opacity: .7; white-space: nowrap; }
    .fu-giro dd { margin: 0; overflow-wrap: anywhere; user-select: all; }
    .fu-giro-hinweis { opacity: .7; font-size: .8125rem; margin-top: .5rem; }
</style>

<div class="fu-giro">
    @foreach ($zahlung['warnungen'] as $warnung)
        <p class="fu-giro-warnung">⚠ {{ $warnung }}</p>
    @endforeach

    @if ($zahlung['sperre'] !== null)
        <p class="fu-giro-sperre">Kein GiroCode: {{ $zahlung['sperre'] }}</p>
    @else
        <div class="fu-giro-inhalt">
            {{-- Das SVG erzeugt Fundus selbst aus geprüften Angaben (bacon-qr-code); es enthält keinen fremden Text als Markup --}}
            <div class="fu-giro-code" role="img" aria-label="GiroCode für die Überweisung">{!! Girocodeerzeugung::svg($zahlung['inhalt']) !!}</div>
            <dl>
                <dt>Empfänger</dt><dd>{{ $zahlung['empfaenger'] }}</dd>
                <dt>IBAN</dt><dd>{{ trim(chunk_split($zahlung['iban'], 4, ' ')) }}</dd>
                <dt>Betrag</dt><dd><strong>{{ Anzeige::euro($zahlung['betrag']) }}</strong></dd>
                <dt>Verwendungszweck</dt><dd>{{ $zahlung['zweck'] }}</dd>
                @if ($zahlung['bezahlt_am'] !== null)
                    <dt>Bezahlt</dt><dd>{{ Anzeige::zeitpunkt($zahlung['bezahlt_am']) }}{{ $zahlung['bezahlt_von'] !== null ? ', '.$zahlung['bezahlt_von'] : '' }}</dd>
                @endif
            </dl>
        </div>
        <p class="fu-giro-hinweis">Mit der Banking-App scannen und dort Empfänger, IBAN und Betrag mit der Rechnung vergleichen. Danach „Als bezahlt kennzeichnen“; der Kontoumsatz wird wie gewohnt zugeordnet.</p>
    @endif
</div>

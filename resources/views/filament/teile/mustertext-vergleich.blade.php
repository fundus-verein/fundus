{{-- Alt und neu nebeneinander, zum Aufklappen (App\Kommunikation\Mustertexte::vergleich) --}}
<div style="font-size: .8rem;">
    <div style="font-weight: 600; margin-bottom: .25rem;">Was ändert sich?</div>
    @foreach ($zeilen as $z)
        <details style="border-top: 1px solid rgba(127,127,127,.2); padding: .25rem 0;">
            <summary style="cursor: pointer;">{{ $z['bezeichnung'] }} <span style="opacity: .65;">(Fassung {{ $z['version'] }}, ab {{ date('d.m.Y', strtotime($z['gilt_ab'])) }})</span></summary>
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(18rem, 1fr)); gap: 1rem; margin-top: .3rem;">
                @foreach (['Bisher' => [$z['alt_betreff'], $z['alt_text']], 'Neu' => [$z['betreff'], $z['text']]] as $titel => [$betreff, $text])
                    <div><strong>{{ $titel }}:</strong> {{ $betreff }}<pre style="white-space: pre-wrap; overflow-wrap: anywhere; font-size: .75rem; margin-top: .25rem;">{{ $text }}</pre></div>
                @endforeach
            </div>
        </details>
    @endforeach
</div>

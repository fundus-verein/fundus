{{--
    Ein Eintrag des Änderungsprotokolls im Dialog (Backlog 3, Teil C): Kopfangaben und Felder alt → neu.
    Erwartet: $eintrag (Protokolleintrag mit geladenem benutzer)
--}}
@php
    use App\Protokoll\Protokollanzeige;

    $wer = $eintrag->benutzer?->name ?? ($eintrag->benutzer_id === null ? 'System' : 'Benutzer '.$eintrag->benutzer_id);
@endphp
<div style="display: flex; flex-direction: column; gap: .5rem; font-size: .8125rem;">
    <div style="display: flex; flex-wrap: wrap; gap: .25rem 1.5rem;">
        <span><span style="opacity: .65;">Wann</span> <strong>{{ $eintrag->zeitpunkt->timezone(config('app.timezone'))->format('d.m.Y H:i:s') }}</strong></span>
        <span><span style="opacity: .65;">Wer</span> <strong>{{ $wer }}</strong></span>
        <span><span style="opacity: .65;">Art</span> <strong>{{ $eintrag->aenderungsart ?? '–' }}</strong></span>
        <span><span style="opacity: .65;">Quelle</span> <strong>{{ $eintrag->quelle ?? '–' }}</strong></span>
        <span><span style="opacity: .65;">Datensatz</span> <strong>{{ $eintrag->tabelle }} {{ $eintrag->datensatz }}</strong></span>
    </div>
    @if (filled($eintrag->vorgang) || filled($eintrag->bezug))
        <div><span style="opacity: .65;">Vorgang</span> {{ $eintrag->vorgang }}{{ filled($eintrag->bezug) ? ' · '.\App\Protokoll\Protokollanzeige::bezug($eintrag->bezug) : '' }}</div>
    @endif
    @if (filled($eintrag->kommentar))
        <div><span style="opacity: .65;">Grund</span> {{ $eintrag->kommentar }}</div>
    @endif
    <table class="fu-tabelle">
        <thead>
            <tr>
                <th style="width: 28%;">Feld</th>
                <th>Vorher</th>
                <th>Nachher</th>
            </tr>
        </thead>
        <tbody>
            @forelse (Protokollanzeige::aenderungen($eintrag) as $a)
                <tr>
                    <td style="font-weight: 600;">{{ $a['name'] }}</td>
                    <td style="opacity: .75;">{{ $a['alt'] ?? '–' }}</td>
                    <td>{{ $a['neu'] ?? '–' }}</td>
                </tr>
            @empty
                <tr><td colspan="3" style="opacity: .7;">Keine Feldänderung.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>

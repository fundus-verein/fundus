{{--
    Empfängerliste einer Aussendung (App\Filament\Seiten\PostUndDokumente\Aussendungsliste): je Partner
    der Kanal, das Ziel und warum. Ohne Kanal steht dort der Grund (keine Einwilligung, nicht zustellbar …).
    Herausgenommene (11.3) stehen durchgestrichen mit Begründung. Vor der Freigabe zeigt der Dialog statt der Tabelle
    Häkchen zum Herausnehmen; dann kommt hier nur die Zeile mit der Aufteilung ($empfaenger leer), bei der
    Beitragsinformation dazu der Hinweis, dass Herausgenommene unter „Beitragsinformation offen“ bleiben ($hinweis).
--}}
<div style="display: grid; gap: .5rem; font-size: .8125rem;">
    <div><strong>{{ $aufteilung }}</strong></div>
    @if (($hinweis ?? null) !== null)
    <div role="note" class="fu-dublette">⚠ {{ $hinweis }}</div>
    @endif
    @if (count($empfaenger) > 0)
    <div style="max-height: 26rem; overflow-y: auto;">
        <table class="fu-tabelle">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Kanal</th>
                    <th>Ziel</th>
                    <th>Warum</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($empfaenger as $e)
                    <tr>
                        <td>@if ($e->herausgenommen_grund !== null)<s>{{ $e->name }}</s> <span style="opacity: .8;">(herausgenommen: {{ $e->herausgenommen_grund }})</span>@else{{ $e->name }}@endif @if ($e->eigener_text !== null) <span style="color: var(--warning-600);">(Text bearbeitet)</span>@endif</td>
                        <td>
                            {{ match ($e->kanal) { 'email' => 'E-Mail', 'brief' => 'Brief', 'portal' => 'Portal', default => '–' } }}
                            @if ($e->klaerung) <span title="Klärungsfall: E-Mail fehlt oder ist unzustellbar">⚠</span> @endif
                        </td>
                        <td>{{ $e->ziel ?? $e->ausgeschlossen }}</td>
                        <td style="opacity: .8;">{{ $e->begruendung }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @endif
</div>

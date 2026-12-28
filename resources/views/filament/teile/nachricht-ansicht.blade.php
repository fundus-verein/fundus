{{--
    Eine gesendete Nachricht von Fundus (ZeigtKorrespondenz::nachrichtAnsehenAction, Fachkonzept 11.3):
    Kopfdaten, Zustellstand, Anhänge und der Inhalt als Momentaufnahme. Briefe zeigt der Knopf „Brief als PDF“.
--}}
@php
    $feld = 'opacity: .7; padding-right: .75rem; white-space: nowrap; vertical-align: top;';
    $ereignisText = ['versendet' => 'versendet', 'fehlgeschlagen' => 'Versand fehlgeschlagen', 'unzustellbar' => 'unzustellbar (Rückläufer)'];
@endphp
@if ($daten === null)
    <p style="opacity: .7;">Die Nachricht gibt es nicht oder sie gehört nicht zu diesem Partner.</p>
@else
    @php $n = $daten['nachricht']; @endphp
    <div style="display: grid; gap: .5rem; font-size: .8125rem;">
        <table style="border-collapse: collapse;">
            <tr><td style="{{ $feld }}">An</td><td>{{ $n->ziel }} <span style="opacity: .7;">· {{ \App\Kommunikation\Vorlagen::KANAL[$n->kanal] ?? $n->kanal }} · {{ $n->zweck }}</span></td></tr>
            <tr><td style="{{ $feld }}">Erstellt</td><td>{{ date('d.m.Y H:i', strtotime($n->erzeugt_am)) }}@if ($n->ausgang) <span style="opacity: .7;">· {{ $n->ausgang }}</span>@endif @include('filament.teile.vermerk', ['text' => $n->ausgang_vermerk ?? null])</td></tr>
            @if ($n->nachsendungen !== [])
                <tr><td style="{{ $feld }}">Nachgesandt</td><td>als Brief, erstellt @foreach ($n->nachsendungen as $am){{ date('d.m.Y H:i', strtotime($am)) }}@if (! $loop->last), @endif @endforeach</td></tr>
            @endif
            @if ($n->nachgesandt_von_am)
                <tr><td style="{{ $feld }}">Nachsendung</td><td>der E-Mail vom {{ date('d.m.Y H:i', strtotime($n->nachgesandt_von_am)) }}</td></tr>
            @endif
            @if ($daten['bearbeitungen'] !== [])
                <tr><td style="{{ $feld }}">Bearbeitet</td><td>
                    @foreach ($daten['bearbeitungen'] as $b)
                        <div>{{ date('d.m.Y H:i', strtotime($b->bearbeitet_am)) }} {{ $b->name }}@if ($b->grund): {{ $b->grund }}@endif</div>
                    @endforeach
                </td></tr>
            @endif
            @if ($daten['ruecknahmen'] !== [])
                <tr><td style="{{ $feld }}">Freigabe zurückgenommen</td><td>
                    @foreach ($daten['ruecknahmen'] as $r)
                        <div>{{ date('d.m.Y H:i', strtotime($r->zurueckgenommen_am)) }} {{ $r->name }}@if ($r->grund): {{ $r->grund }}@endif <span style="opacity: .7;">· freigegeben {{ date('d.m.Y H:i', strtotime($r->freigegeben_am)) }} {{ $r->freigegeben_von_name }}</span></div>
                    @endforeach
                </td></tr>
            @endif
            @if ($daten['ereignisse'] !== [])
                <tr><td style="{{ $feld }}">Zustellung</td><td>
                    @foreach ($daten['ereignisse'] as $e)
                        <div @if ($e->ereignis !== 'versendet') style="color: rgb(220 38 38);" @endif>
                            {{ date('d.m.Y H:i', strtotime($e->zeitpunkt)) }} {{ $ereignisText[$e->ereignis] ?? $e->ereignis }}@if ($e->detail): {{ $e->detail }}@endif
                        </div>
                    @endforeach
                </td></tr>
            @endif
            @if ($daten['anlagen'] !== [])
                <tr><td style="{{ $feld }}">Anhänge</td><td>
                    @foreach ($daten['anlagen'] as $a)
                        @if ($a->sichtbar)
                            <a href="{{ route('filament.verwaltung.dokument.herunterladen', ['version' => $a->version_id]) }}" {{ \App\Filament\Dokumentvorschau::klick((int) $a->dokument_id) }} style="text-decoration: underline;">{{ $a->dateiname }}</a>
                        @else
                            <span title="Diese Dokumentklasse darfst du nicht sehen.">{{ $a->dateiname }}</span>
                        @endif
                        @if (! $loop->last) · @endif
                    @endforeach
                </td></tr>
            @endif
        </table>
        @if ($n->kanal === 'brief')
            @include('filament.teile.mail-rahmen', ['html' => null, 'text' => (string) $n->inhalt_text, 'hoehe' => 'calc(100vh - 24rem)',
                'hinweis' => $n->inhalt_satz !== null ? 'Den Brief wie gedruckt zeigt „Brief als PDF“.' : null])
        @else
            @include('filament.teile.mail-rahmen', ['html' => $daten['html'], 'text' => (string) $n->inhalt_text, 'hoehe' => 'calc(100vh - 24rem)'])
        @endif
    </div>
@endif

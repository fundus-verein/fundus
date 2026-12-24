{{--
    Reiter „Änderungen“ der Partneransicht (Backlog 3, Teil B): was am Partner und seinen Unterzeilen geändert wurde,
    aus dem Änderungsprotokoll (Fachkonzept 5.3), je fachlichem Schritt eine Zeile (Protokollzeilen). Neueste zuerst,
    aus höchstens PartnerAnsicht::PROTOKOLL_ZEILEN Einträgen.
    Erwartet: $aenderungen (array{zeilen: list<Protokollzeile>, mehr: bool})
--}}
@php
    $zeigen = $aenderungen['zeilen'];
    $mehr = $aenderungen['mehr'];
@endphp
<x-filament::section heading="Änderungen">
    <x-slot name="afterHeader">
        @if (\App\Filament\Seiten\Verwaltung\Aenderungsprotokoll::canAccess())
            <a href="{{ \App\Filament\Seiten\Verwaltung\Aenderungsprotokoll::getUrl() }}" style="font-size: .8125rem; text-decoration: underline; opacity: .8;">Ganzes Änderungsprotokoll</a>
        @endif
    </x-slot>
    <table class="fu-tabelle">
        <thead>
            <tr>
                <th style="width: 8.5rem;">Wann</th>
                <th style="width: 9rem;">Wer</th>
                <th style="width: 16rem;">Was</th>
                <th>Geändert</th>
                <th style="width: 14rem;">Grund</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($zeigen as $z)
                <tr>
                    <td style="white-space: nowrap;">{{ $z->eintrag->zeitpunkt->timezone(config('app.timezone'))->format('d.m.Y H:i') }}</td>
                    <td>{{ $z->wer() }}</td>
                    <td>
                        <strong style="font-weight: 600;">{{ $z->was }}</strong>
                        @if ($z->vorgang() !== null)
                            <div style="opacity: .65;">{{ $z->vorgang() }}</div>
                        @endif
                    </td>
                    <td>
                        @foreach ($z->felder as $a)
                            <div>
                                <span style="opacity: .65;">{{ $a['name'] }}:</span>
                                @if ($z->art === 'geaendert')
                                    <span style="opacity: .65;">{{ $a['alt'] ?? '–' }}</span> → <strong>{{ $a['neu'] ?? '–' }}</strong>
                                @else
                                    {{ $z->art === 'geloescht' ? $a['alt'] : $a['neu'] }}
                                @endif
                            </div>
                        @endforeach
                    </td>
                    <td>
                        {{ $z->kommentar() }}
                        @if ($z->grund() !== null)
                            <div style="opacity: .65;">{{ $z->grund() }}</div>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" style="opacity: .7;">Keine Änderungen protokolliert.</td></tr>
            @endforelse
        </tbody>
    </table>
    @if ($mehr)
        <p style="font-size: .8125rem; opacity: .7; margin-top: .4rem;">Nur die jüngsten Änderungen. Ältere stehen im ganzen Änderungsprotokoll.</p>
    @endif
</x-filament::section>

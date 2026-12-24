{{-- Monatskalender, siehe App\Filament\Seiten\Vereinsleben\Kalender. --}}
<x-filament-panels::page>
    <div style="overflow-x: auto;">
        <table style="width: 100%; min-width: 44rem; table-layout: fixed; border-collapse: collapse; font-size: .8rem;">
            <thead>
                <tr>@foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $t)<th scope="col" style="text-align: left; padding: .3rem .4rem; font-weight: 600;">{{ $t }}</th>@endforeach</tr>
            </thead>
            <tbody>
                @foreach ($wochen as $woche)
                    <tr>
                        @foreach ($woche as $tag)
                            <td style="vertical-align: top; height: 5.5rem; padding: .3rem .4rem; border: 1px solid color-mix(in srgb, currentColor 15%, transparent); {{ $tag['imMonat'] ? '' : 'opacity: .55;' }}">
                                <div style="{{ $tag['heute'] ? 'font-weight: 700; text-decoration: underline;' : '' }}">{{ $tag['datum']->day }}</div>
                                @foreach ($tag['termine'] as $t)
                                    @php($stil = 'display: block; margin-top: .2rem; padding: .1rem .35rem; border-radius: .25rem; overflow-wrap: anywhere; background: color-mix(in srgb, '.($t['art'] === 'versammlung' ? '#b45309' : '#0f766e').' 15%, transparent);'.($t['abgesagt'] ? ' text-decoration: line-through;' : ''))
                                    @if ($t['url'] !== '')
                                        <a href="{{ $t['url'] }}" style="{{ $stil }}">{{ $t['ab'] === $tag['datum']->toDateString() ? $t['zeit'].' ' : '' }}{{ $t['titel'] }}</a>
                                    @else
                                        <span style="{{ $stil }}">{{ $t['zeit'] }} {{ $t['titel'] }}</span>
                                    @endif
                                @endforeach
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-filament-panels::page>

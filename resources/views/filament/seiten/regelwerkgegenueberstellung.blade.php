{{-- Gegenüberstellung alt/neu (Fachkonzept 12.5, 14.1). Gestrichenes links durchgestrichen, Neues rechts unterstrichen
     und hinterlegt: auch schwarzweiß gedruckt erkennbar, nicht nur an der Farbe (WCAG 1.4.1). --}}
@php($datum = fn (?string $tag): string => $tag === null ? 'noch nicht beschlossen' : 'gültig ab '.date('d.m.Y', (int) strtotime($tag)))
<x-druckseite :verein="$verein" :titel="'Gegenüberstellung '.$fassungAlt->bezeichnung" schrift="10pt">
    <style>
        .fu-synopse { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .fu-synopse th, .fu-synopse td { border: 1px solid #a1a1aa; padding: .35rem .5rem; vertical-align: top; text-align: left; overflow-wrap: anywhere; }
        .fu-synopse th { background: #f4f4f5; font-weight: 600; }
        .fu-synopse tr.gleich td { color: #52525b; }
        .fu-synopse del, .fu-synopse ins { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .fu-synopse del { text-decoration: line-through; background: #fee2e2; color: #7f1d1d; }
        .fu-synopse ins { text-decoration: underline; background: #dcfce7; color: #14532d; }
        @media print { .fu-synopse tr { break-inside: avoid; } .fu-synopse thead { display: table-header-group; } }
    </style>

    <p style="margin: 0 0 .75rem;">
        Fassung {{ $fassungAlt->nummer }} ({{ $datum($fassungAlt->wirksam_ab) }}) und Fassung {{ $fassungNeu->nummer }} ({{ $datum($fassungNeu->wirksam_ab) }}).
        @if ($fehler === null)
            {{ $geaendert === 0 ? 'Der Wortlaut ist gleich.' : ($geaendert === 1 ? '1 Absatz ist geändert.' : $geaendert.' Absätze sind geändert.') }}
            Gestrichenes ist <del style="text-decoration: line-through;">durchgestrichen</del>, Neues <ins style="text-decoration: underline;">unterstrichen</ins>.
        @endif
    </p>
    @if ($fassungNeu->aenderungen)
        <p style="margin: 0 0 .75rem; white-space: pre-line;"><strong>Änderungen laut Fassung {{ $fassungNeu->nummer }}:</strong> {{ $fassungNeu->aenderungen }}</p>
    @endif

    @if ($fehler !== null)
        <p role="alert" style="border: 1px solid #f59e0b; background: #fffbeb; padding: .5rem .75rem;">{{ $fehler }}</p>
    @else
        <table class="fu-synopse">
            <thead>
                <tr><th scope="col">Bisherige Fassung ({{ $fassungAlt->nummer }})</th><th scope="col">Neue Fassung ({{ $fassungNeu->nummer }})</th></tr>
            </thead>
            <tbody>
                @foreach ($zeilen as $zeile)
                    <tr class="{{ $zeile['art'] }}">
                        <td>{!! $zeile['alt'] ?? '' !!}</td>
                        <td>{!! $zeile['neu'] ?? '' !!}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif
</x-druckseite>

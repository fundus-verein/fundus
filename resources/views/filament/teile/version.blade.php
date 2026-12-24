{{-- Unten in der Seitenleiste: die eigenen Rollen heute und der Stand des Codes (App\Support\Version). Nur für Angemeldete. --}}
@php
    $userId = auth()->id();
    $rollen = is_int($userId) ? app(\App\Zugang\Berechtigungen::class)->rollenAm($userId, now()->toDateString()) : [];
    $rollennamen = $rollen === [] ? [] : \Illuminate\Support\Facades\DB::table('rolle')->pluck('bezeichnung', 'schluessel')->all();
    $commit = \App\Support\Version::commit();
    $release = \App\Support\Version::release();
@endphp
{{-- Inline-Stile: eigene Tailwind-Klassen kennt das fertige Filament-CSS nicht --}}
<div x-show="$store.sidebar.isOpen" class="fi-sidebar-version"
     style="padding: 0.75rem 1.5rem; font-size: 0.75rem; line-height: 1rem; color: var(--gray-500);">
    @if ($rollen !== [])
        <div class="fi-sidebar-rollen" title="Deine Rollen heute" style="display: flex; flex-wrap: wrap; gap: 0.25rem; margin-bottom: 0.5rem;">
            @foreach ($rollen as $rolle)
                <x-filament::badge size="sm" color="gray">{{ $rollennamen[$rolle] ?? $rolle }}</x-filament::badge>
            @endforeach
        </div>
    @endif
    Fundus
    @if ($release !== null)
        <span style="font-weight: 500;">{{ $release }}</span>
    @endif
    @if ($commit !== null)
        · <a href="{{ \App\Support\Version::quellcodeUrl() }}" target="_blank" rel="noopener noreferrer" style="font-family: ui-monospace, monospace; text-decoration: underline;" title="Commit {{ $commit }} auf GitHub öffnen">{{ \App\Support\Version::commitKurz() }}</a>
    @elseif ($release === null)
        · Stand unbekannt
    @endif
</div>

{{--
    Gemeinsamer Rahmen der Druckseiten in der Verwaltung (Inventarverzeichnis, Bestandsbestätigung, Teilnehmer-
    und Helferliste): Knopf „Drucken“, beim Drucken ohne Navigation und auf weißem Grund, oben der Vereinsname und
    der Titel. Vorher hatte jede Seite denselben Block kopiert (Analyse 20.11.2026).

    <x-druckseite :verein="$verein" titel="…" schrift="11pt"> … </x-druckseite>
--}}
@props(['verein', 'titel', 'schrift' => '11pt'])

<x-filament-panels::page>
    <style>
        @media print {
            {{-- Überlagerung und Menüknopf: Beim Drucken ist die Seite schmal wie ein Telefon, Filament zeigt dann das mobile Menü --}}
            .fi-sidebar, .fi-sidebar-close-overlay, .fi-layout-sidebar-toggle-btn-ctn, .fi-topbar, .fi-header, .fi-breadcrumbs, .fundus-nicht-drucken, .fi-page-sub-navigation-tabs, .fi-sub-navigation { display: none !important; }
            .fi-main, .fi-page, .fi-main-ctn { padding: 0 !important; margin: 0 !important; max-width: none !important; }
            body { background: #fff !important; }
            .fundus-druck { font-size: {{ $schrift }}; color: #000; }
        }
    </style>

    <div class="fundus-nicht-drucken" style="margin-bottom: .5rem;">
        <x-filament::button icon="heroicon-o-printer" onclick="window.print()">Drucken</x-filament::button>
    </div>

    {{-- Vereinslogo rechts oben wie im Brief (26.11.2026); ohne Logo bleibt nur der Name --}}
    @php($logo = \App\Kommunikation\Erscheinungsbild::webLogo(now()->toDateString()))
    <div class="fundus-druck" style="background: #fff; color: #000; padding: 1rem;">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 1rem;">
            <div>
                <div style="font-size: .9em;">{{ $verein }}</div>
                <h2 style="font-size: 1.3em; font-weight: 700; margin: .5rem 0;">{{ $titel }}</h2>
            </div>
            @if ($logo)
                <img src="{{ $logo['adresse'] }}" alt="{{ $logo['alt'] }}" style="height: 3rem; width: auto; max-width: 12rem; object-fit: contain;">
            @endif
        </div>
        {{ $slot }}
    </div>
</x-filament-panels::page>

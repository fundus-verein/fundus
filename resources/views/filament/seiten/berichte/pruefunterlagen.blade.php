{{-- Prüfunterlagen (Fachkonzept 19.1 Regel 5). Übersicht als Karten, eine gewählte Unterlage als Druckseite. --}}
@if ($html === null)
    <x-filament-panels::page>
        <p class="text-sm text-gray-600 dark:text-gray-400">
            Die Unterlagen gehören zum Programmstand dieser Installation{{ $stand !== '' ? ' ('.$stand.')' : '' }} und ändern sich mit jedem Update.
            Als PDF speichern: Unterlage öffnen, „Drucken“ und als Ziel „Als PDF speichern“ wählen. Der Vereins-Export enthält sie ebenfalls.
        </p>
        <div class="grid gap-4 md:grid-cols-3">
            @foreach ($unterlagen as $schluessel => $unterlage)
                <x-filament::section>
                    <x-slot name="heading">{{ $unterlage['titel'] }}</x-slot>
                    <p class="mb-3 text-sm">{{ $unterlage['zweck'] }}</p>
                    <x-filament::button tag="a" :href="\App\Filament\Seiten\Berichte\Pruefunterlagenseite::getUrl(['art' => $schluessel])" icon="heroicon-o-document-text">Öffnen</x-filament::button>
                </x-filament::section>
            @endforeach
        </div>
    </x-filament-panels::page>
@else
    <x-druckseite :verein="$verein" :titel="$this->getTitle()" schrift="10pt">
        <style>
            .fu-unterlage { line-height: 1.45; }
            .fu-unterlage h1 { font-size: 1.4em; font-weight: 700; margin: 1.2em 0 .5em; }
            .fu-unterlage h2 { font-size: 1.2em; font-weight: 700; margin: 1.2em 0 .4em; }
            .fu-unterlage h3, .fu-unterlage h4 { font-weight: 600; margin: 1em 0 .3em; }
            .fu-unterlage p, .fu-unterlage ul, .fu-unterlage ol { margin: .4em 0; }
            .fu-unterlage ul { list-style: disc; padding-left: 1.4em; }
            .fu-unterlage ol { list-style: decimal; padding-left: 1.6em; }
            .fu-unterlage table { border-collapse: collapse; width: 100%; margin: .5em 0; font-size: .92em; }
            .fu-unterlage th, .fu-unterlage td { border: 1px solid #a1a1aa; padding: .25rem .4rem; vertical-align: top; text-align: left; overflow-wrap: break-word; hyphens: auto; }
            {{-- „anywhere“ nur für Code: sonst schrumpft die Spalte „Angabe“ auf einen Buchstaben je Zeile --}}
            .fu-unterlage td code { overflow-wrap: anywhere; }
            .fu-unterlage th { background: #f4f4f5; }
            .fu-unterlage code { font-size: .9em; background: #f4f4f5; padding: 0 .2em; }
            .fu-unterlage pre { white-space: pre-wrap; background: #f4f4f5; padding: .5em; }
            .fu-unterlage a { text-decoration: underline; }
            @media print { .fu-unterlage tr, .fu-unterlage pre { break-inside: avoid; } .fu-unterlage thead { display: table-header-group; } }
        </style>
        <p style="margin: 0 0 .5rem; font-size: .9em;">Fassung für den Programmstand {{ $stand !== '' ? $stand : 'unbekannt' }}, abgerufen am {{ now()->format('d.m.Y') }}.</p>
        <div class="fu-unterlage">{!! $html !!}</div>
    </x-druckseite>
@endif

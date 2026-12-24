{{-- Thema des Vorstands, siehe App\Filament\Seiten\Vorstand\Themenakte. --}}
@php($zeit = fn (string $ts): string => \Illuminate\Support\Carbon::parse($ts)->timezone(config('app.timezone'))->format('d.m.Y H:i'))
<x-filament-panels::page>
    <x-filament::section>
        <p style="font-size: .75rem; opacity: .7;">{{ $t->von }}, {{ $zeit($t->angelegt_am) }}@if ($t->antrag) · Antrag {{ $t->antrag }}@endif</p>
        @if ($t->beschreibung)<p style="white-space: pre-line; font-size: .875rem; margin-top: .35rem;">{{ $t->beschreibung }}</p>@endif
        @if ($t->geschlossen_am)<p style="font-size: .875rem; margin-top: .5rem;"><strong>Geschlossen am {{ $zeit($t->geschlossen_am) }}@if ($t->geschlossen_von ?? null) von {{ \App\Protokoll\Erfassung::name($t->geschlossen_von) }}@endif.</strong> {{ $t->ergebnis }}</p>@endif
    </x-filament::section>

    @foreach ($beitraege as $b)
        <x-filament::section>
            <p style="font-size: .75rem; opacity: .7;">{{ $b->von }}, {{ $zeit($b->verfasst_am) }}</p>
            <p style="white-space: pre-line; font-size: .875rem; margin-top: .35rem;">{{ $b->text }}</p>
            @if ($b->version_id)
                <p style="font-size: .8125rem; margin-top: .35rem;"><a href="{{ route('filament.verwaltung.dokument.herunterladen', ['version' => $b->version_id]) }}" {{ \App\Filament\Dokumentvorschau::klick((int) $b->dokument_id) }} style="text-decoration: underline;">{{ $b->dokument }}</a></p>
            @endif
        </x-filament::section>
    @endforeach

    @if ($aufgaben !== [])
        {{-- Aufgaben sind seit 1.12.2026 Wiedervorlagen mit „nur Vorstand“ (Start › Wiedervorlagen, Vorstand › Aufgaben) --}}
        <x-filament::section heading="Aufgaben">
            <ul style="font-size: .875rem; display: grid; gap: .25rem;">
                @foreach ($aufgaben as $a)
                    <li>{{ $a->titel }} ({{ $a->ist_rolle ? 'Rolle '.$a->wer : $a->wer }}@if ($a->datum), bis {{ date('d.m.Y', strtotime($a->datum)) }}@endif): {{ $a->status }}</li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</x-filament-panels::page>

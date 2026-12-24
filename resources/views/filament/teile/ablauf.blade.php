{{--
    Baukasten „Ablauf“ (App\Filament\Ablauf\Ablaufstand, 24.11.2026): Schrittleiste, darunter
    „Nächster Schritt“ und bei Vier Augen der Hinweis auf die zweite Person. Eine Ansicht für alle
    Abläufe, damit sie gleich aussehen. Farben aus Filament (hell und dunkel), nichts von fremden Servern.
--}}
@php
    use App\Filament\Ablauf\Schrittzustand;
    $groesse = $kompakt ? 'font-size:.75rem;padding:.05rem .4rem;' : 'font-size:.85rem;padding:.2rem .6rem;';
@endphp
<div data-ablauf style="display:flex;flex-direction:column;gap:.4rem">
    <nav aria-label="Schritte" style="display:flex;gap:.35rem;flex-wrap:{{ $kompakt ? 'nowrap' : 'wrap' }};align-items:center">
        @foreach ($stand->schritte as $i => $s)
            @unless ($loop->first)<span aria-hidden="true" style="color:var(--gray-400)">›</span>@endunless
            @php
                $stil = match ($s->zustand) {
                    Schrittzustand::Aktuell => 'background:var(--primary-600);border-color:var(--primary-600);color:white;font-weight:600;',
                    Schrittzustand::Erledigt => 'border-color:var(--success-600);color:var(--success-700);',
                    Schrittzustand::Entfaellt => 'border-color:var(--gray-200);color:var(--gray-400);text-decoration:line-through;',
                    Schrittzustand::Offen => 'border-color:var(--gray-300);color:var(--gray-500);',
                };
                $zeichen = $s->zustand === Schrittzustand::Erledigt ? '✓' : ($i + 1).'.';
                $tonfarbe = match ($s->ton) { 'gefahr' => 'var(--danger-600)', 'erfolg' => 'var(--success-600)', default => null };
                // Kompakt (in Tabellenzeilen) trägt nur der aktuelle Schritt seinen Namen; die übrigen zeigen ✓ oder die Nummer, der Name steht im Tooltip
                $mitName = ! $kompakt || $s->zustand === Schrittzustand::Aktuell;
                $text = $mitName ? $zeichen.' '.$s->bezeichnung : $zeichen;
                $zusatz = $s->zusatz !== null && ($mitName || $s->ton === 'gefahr') ? $s->zusatz : null;
            @endphp
            <{{ $s->url === null ? 'span' : 'a' }} @if ($s->url !== null) href="{{ $s->url }}" @endif
                data-schritt="{{ $s->zustand->value }}" @if ($s->zustand === Schrittzustand::Aktuell) aria-current="step" @endif
                @unless ($mitName) title="{{ $s->bezeichnung }}" aria-label="{{ $zeichen }} {{ $s->bezeichnung }}" @endunless
                style="border:1px solid;border-radius:.4rem;white-space:nowrap;{{ $groesse }}{{ $stil }}">{{ $text }}@if ($zusatz !== null) <span @if ($tonfarbe !== null && $s->zustand !== Schrittzustand::Aktuell) style="color:{{ $tonfarbe }}" @endif>{{ $zusatz }}</span>@endif</{{ $s->url === null ? 'span' : 'a' }}>
        @endforeach
    </nav>
    @unless ($kompakt)
        @if ($stand->ende !== null)
            <div data-ablauf-ende style="padding:.4rem .75rem;border-radius:.4rem;border-left:4px solid var(--gray-400);background:color-mix(in srgb, var(--gray-400) 10%, transparent)">
                {{ $stand->ende }}
            </div>
        @elseif ($stand->naechster !== null || $stand->wartet !== null)
            @php $farbe = $stand->wartet !== null ? 'var(--warning-500)' : 'var(--primary-600)'; @endphp
            <div data-ablauf-naechster style="padding:.4rem .75rem;border-radius:.4rem;border-left:4px solid {{ $farbe }};background:color-mix(in srgb, {{ $farbe }} 10%, transparent)">
                @if ($stand->wartet !== null)<strong>{{ $stand->wartet }}</strong>@if ($stand->naechster !== null)<br>@endif @endif
                @if ($stand->naechster !== null)<strong>Nächster Schritt:</strong> {{ $stand->naechster }}@endif
            </div>
        @endif
        @if ($stand->hinweis !== null)
            <div style="font-size:.85rem;color:var(--gray-500)">{{ $stand->hinweis }}</div>
        @endif
    @endunless
</div>

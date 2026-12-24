{{-- Zusammenfassung „Zu erledigen“ (Fachkonzept 11.3): nur Titel, Anzahl, Veränderung und Link, keine Namen oder Beträge --}}
<p>Guten Tag {{ $name }},</p>
<p>in Fundus ({{ $verein }}) ist in diesen Arbeitslisten etwas offen. Die Zahl in Klammern ist die Veränderung seit der letzten Zusammenfassung{{ $seit !== null ? ' vom '.$seit : '' }}.</p>
@foreach ($bereiche as $bereich => $listen)
<p style="margin-bottom: 0.25em;"><strong>{{ $bereich }}</strong></p>
<ul style="margin-top: 0;">
@foreach ($listen as $l)
    @php
        // Anzahl und Veränderung vorher zusammensetzen: „{{ }}@if“ direkt hintereinander rendert Blade falsch
        $v = $l['veraenderung'];
        $zahl = $l['anzahl'].($v === null || $v === 0 ? '' : ' ('.($v > 0 ? '+'.$v : '−'.abs($v)).')');
    @endphp
    <li><a href="{{ $l['url'] }}">{{ $l['titel'] }}</a>: {{ $zahl }}</li>
@endforeach
</ul>
@endforeach
<p>Die Links führen direkt in die Liste; vorher fragt Fundus nach der Anmeldung. Alle Arbeitslisten stehen auch auf der <a href="{{ $start }}">Startseite</a>.</p>
<p>Wie oft du diese Mail bekommst, stellst du auf deiner <a href="{{ $profil }}">Profilseite</a> ein.</p>
<p>{{ $verein }}</p>

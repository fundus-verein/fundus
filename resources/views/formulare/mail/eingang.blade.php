<p>Guten Tag{{ trim($vorname.' '.$nachname) !== '' ? ' '.trim($vorname.' '.$nachname) : '' }},</p>
<p>vielen Dank für Ihren Antrag auf Mitgliedschaft im {{ $verein }}. Er ist bei uns eingegangen und liegt dem Vorstand zur Entscheidung vor.</p>
@if ($mandat)
<p>Ihr SEPA-Lastschriftmandat haben wir mit dem Antrag erhalten. Wir ziehen erst ein, wenn Ihre Aufnahme feststeht, und kündigen den Einzug vorher an.</p>
@endif
<p>Sobald über Ihren Antrag entschieden ist, hören Sie wieder von uns. Haben Sie Fragen, antworten Sie einfach auf diese E-Mail.</p>
<p>{{ $verein }}<br>
<a href="{{ route('formulare.impressum') }}">Impressum</a> · <a href="{{ route('formulare.datenschutz') }}">Datenschutzhinweise</a></p>

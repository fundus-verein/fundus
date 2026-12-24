<p>Guten Tag {{ $name }},</p>
<p>in Fundus ({{ $verein }}) wurde ein Vorgang ohne zweite Person freigegeben, weil der Verein die Zweitfreigabe dafür abgeschaltet hat. Du bekommst diese Meldung zur Nachkontrolle.</p>
<ul>
    <li>Vorgang: {{ $art }}</li>
    <li>Eckdaten: {{ $eckdaten }}</li>
    <li>Ausgeführt von: {{ $wer }}</li>
    <li>Zeitpunkt: {{ $wann }}</li>
</ul>
<p>Bitte sieh dir den Vorgang an. Alle Vorgänge ohne Zweitfreigabe stehen in Fundus unter Kassenbuch › Nachkontrolle. Fällt dir etwas auf, sprich bitte die ausführende Person und den Vorstand an.</p>
<p>{{ $verein }}</p>

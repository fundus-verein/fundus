<p>Guten Tag {{ $name }},</p>
@if ($intakt)
<p>das Änderungsprotokoll von Fundus ({{ $verein }}) ist heute geprüft worden und ist <strong>intakt</strong>.</p>
@else
<p><strong>Das Änderungsprotokoll von Fundus ({{ $verein }}) ist NICHT intakt.</strong> Die Prüfkette bricht bei Eintrag {{ $abweichung }}. Das kann bedeuten, dass jemand einen Eintrag nachträglich geändert oder gelöscht hat. Bitte informiere sofort den Vorstand und die Kassenprüfung und lass nichts mehr ändern, bis die Ursache geklärt ist.</p>
@endif
<ul>
    <li>Zeitpunkt der Prüfung: {{ $zeitpunkt }}</li>
    <li>Einträge im Protokoll: {{ $eintraege }}</li>
    <li>Prüfwert (letzter Hash): <code>{{ $pruefwert }}</code></li>
</ul>
<p>Bitte bewahre diese Mail auf. Sie belegt, welchen Stand das Protokoll an diesem Tag hatte: Ändert jemand später einen älteren Eintrag, passt der heutige Prüfwert nicht mehr zur Kette. Die Mail enthält keine Inhalte aus dem Protokoll.</p>
<p>{{ $verein }}</p>

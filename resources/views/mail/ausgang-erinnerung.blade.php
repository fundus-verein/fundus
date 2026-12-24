<p>Guten Tag {{ $name }},</p>
<p>in Fundus ({{ $verein }}) warten Nachrichten, die du erstellt hast, seit mehr als {{ $stunden }} {{ $stunden === 1 ? 'Stunde' : 'Stunden' }} im Ausgang. Sie gehen erst hinaus, wenn jemand sie freigibt:</p>
<ul>
@foreach ($liste as $eintrag)
    <li>{{ $eintrag }}</li>
@endforeach
</ul>
<p>Bitte gib die Nachrichten unter Post und Dokumente › Postausgang › Ausgang frei oder verwirf sie. An jede Nachricht erinnert Fundus nur einmal.</p>
<p>{{ $verein }}</p>

@if ($fuerVerwaltung)
<p>Im Mitgliederportal von {{ $verein }} hat {{ $name }} selbst etwas geändert: {{ $was }}.</p>
@else
<p>Guten Tag {{ $name }},</p>
<p>im Mitgliederportal von {{ $verein }} wurde bei Ihnen geändert: {{ $was }}.</p>
@endif
<ul>
@foreach ($einzelheiten as $zeile)
    <li>{{ $zeile }}</li>
@endforeach
</ul>
@if ($fuerVerwaltung)
<p>Die Änderung steht im Änderungsprotokoll (Quelle „Portal“).</p>
@else
<p>Waren Sie das nicht? Dann melden Sie sich bitte beim Verein, damit wir Ihr Konto prüfen.</p>
@endif
<p>{{ $verein }}</p>

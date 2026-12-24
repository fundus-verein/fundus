<p>Guten Tag {{ $name }},</p>
@if ($warteliste)
<p>vielen Dank für Ihre Anmeldung zu „{{ $veranstaltung }}“ am {{ $wann }}. Leider sind alle Plätze vergeben; Sie stehen auf der Warteliste. Wird ein Platz frei, melden wir uns.</p>
@else
<p>Sie sind zu „{{ $veranstaltung }}“ am {{ $wann }} angemeldet ({{ $personen }} {{ $personen === 1 ? 'Person' : 'Personen' }}). Wir freuen uns auf Sie!</p>
@endif
<p>Können Sie doch nicht kommen, melden Sie sich bitte ab: <a href="{{ $link }}">Abmelden</a></p>
<p>{{ $verein }}<br>
<a href="{{ route('formulare.impressum') }}">Impressum</a> · <a href="{{ route('formulare.datenschutz') }}">Datenschutzhinweise</a></p>

<p>Guten Tag,</p>
<p>jemand – hoffentlich Sie – hat bei {{ $verein }} das Formular „{{ $was }}“ ausgefüllt und diese E-Mail-Adresse angegeben. Damit die Eingabe beim Verein eingeht, bestätigen Sie bitte Ihre Adresse:</p>
<p><a href="{{ $link }}">E-Mail-Adresse bestätigen</a></p>
<p>Der Link gilt {{ $stunden }} Stunden. Danach löschen wir Ihre Eingabe. Wenn Sie das nicht waren, können Sie diese E-Mail einfach löschen; es passiert dann nichts.</p>
<p>{{ $verein }}<br>
<a href="{{ route('formulare.impressum') }}">Impressum</a> · <a href="{{ route('formulare.datenschutz') }}">Datenschutzhinweise</a></p>

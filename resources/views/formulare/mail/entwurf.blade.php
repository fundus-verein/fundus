<p>Guten Tag,</p>
<p>jemand – hoffentlich Sie – hat bei {{ $verein }} einen Förderantrag als Entwurf gespeichert und diese E-Mail-Adresse angegeben. Mit dem folgenden Link machen Sie weiter, laden Anlagen hoch und reichen den Antrag ein:</p>
<p><a href="{{ $link }}">Entwurf öffnen</a></p>
<p>Der Antrag geht erst beim Verein ein, wenn Sie ihn dort einreichen. Der Entwurf bleibt {{ $tage }} Tage nach der letzten Änderung erhalten, danach löschen wir ihn samt Anlagen. Bitte geben Sie den Link nicht weiter: Wer ihn hat, kann Ihren Entwurf lesen und ändern. Wenn Sie das nicht waren, können Sie diese E-Mail einfach löschen.</p>
<p>{{ $verein }}<br>
<a href="{{ route('formulare.impressum') }}">Impressum</a> · <a href="{{ route('formulare.datenschutz') }}">Datenschutzhinweise</a></p>

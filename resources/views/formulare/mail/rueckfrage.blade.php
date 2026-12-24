<p>Guten Tag,</p>
<p>der Vorstand von {{ $verein }} hat eine Rückfrage zu Ihrem Förderantrag {{ $nummer }} („{{ $titel }}“):</p>
<blockquote style="white-space: pre-line;">{{ $frage }}</blockquote>
<p>Mit dem folgenden Link lesen Sie die Frage und antworten, auf Wunsch mit Anlagen:</p>
<p><a href="{{ $link }}">Rückfrage beantworten</a></p>
<p>@if ($frist)Wir bitten um Ihre Antwort bis {{ \Illuminate\Support\Carbon::parse($frist)->format('d.m.Y') }}. @endif Bitte geben Sie den Link nicht weiter: Wer ihn hat, kann in Ihrem Namen antworten.</p>
<p>{{ $verein }}<br>
<a href="{{ route('formulare.impressum') }}">Impressum</a> · <a href="{{ route('formulare.datenschutz') }}">Datenschutzhinweise</a></p>

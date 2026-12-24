{{--
    Fester Rahmen jeder E-Mail (App\Kommunikation\Textsatz::email): Vorlagen-Mails, persönliche Mails und Systemmails.
    Tabellen und HTML-Attribute statt CSS, wo es geht: bgcolor, cellpadding und width verstehen alle Mail-Programme,
    „background“, „padding“ und „border-radius“ nicht (25.11.2026, HTML-Check). Nichts wird von einem
    fremden Server geladen (15.4): Das Logo steckt als eingebettetes Bild in der Mail (Content-ID, „cid:“), nicht als Link.
    Kopf: links der Vereinsname, rechts oben das Logo, darunter eine Linie in der Akzentfarbe; Fuß: Anschrift und
    Kontakt aus dem Erscheinungsbild (Fachkonzept 5.4.0, 11.3), darunter Impressum, Datenschutzhinweise und, wo nötig,
    der Abmeldelink (15.4, 11.3). Fehlt eine Angabe, fällt die Zeile weg.
    Schrift: die Hausschrift Inter, wenn sie beim Empfänger installiert ist, sonst Arial (13.12.2026). Bewusst kein
    Webfont: Gmail und Outlook laden ihn nicht, und ein Abruf beim Öffnen verriete dem Server, wer die Mail liest.
--}}
@php($akzent = $akzent ?? null)
@php($fuss = $fuss ?? [$verein])
@php($schrift = 'font-family: Inter, Arial, Helvetica, sans-serif; color: #18181b;')
<!DOCTYPE html>
<html lang="de">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $betreff }}</title>
</head>
<body bgcolor="#f4f4f5">
    <table role="presentation" width="100%" cellpadding="12" cellspacing="0" border="0" bgcolor="#f4f4f5">
        <tr><td align="center">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" bgcolor="#ffffff" style="max-width: 600px;">
                <tr><td>
                    <table role="presentation" width="100%" cellpadding="16" cellspacing="0" border="0"><tr>
                        <td valign="middle" style="{{ $schrift }} font-size: 16px;"><strong>{{ $verein }}</strong></td>
                        @if ($logo ?? null)
                            <td align="right" valign="middle" width="1%"><img src="{{ $logo }}" alt="{{ $logoAlt ?? $verein }}" height="48" border="0"></td>
                        @endif
                    </tr></table>
                </td></tr>
                <tr><td bgcolor="{{ $akzent ?? '#e4e4e7' }}" height="{{ $akzent ? 3 : 1 }}" style="font-size: 1px;">&nbsp;</td></tr>
                <tr><td>
                    <table role="presentation" width="100%" cellpadding="20" cellspacing="0" border="0"><tr><td style="{{ $schrift }} font-size: 15px;">{!! $inhalt !!}</td></tr></table>
                </td></tr>
                <tr><td bgcolor="#e4e4e7" height="1" style="font-size: 1px;">&nbsp;</td></tr>
                <tr><td>
                    <table role="presentation" width="100%" cellpadding="16" cellspacing="0" border="0"><tr><td style="font-family: Inter, Arial, Helvetica, sans-serif; color: #71717a; font-size: 12px;">
                        @foreach ($fuss as $zeile)
                            {{ $zeile }}@if (! $loop->last)<br>@endif
                        @endforeach
                        {{-- Portal-Link und Pflichtlinks in einer Zeile unter der Anschrift, wie im Textteil (Abnahme 27.11.2026) --}}
                        @php($alleLinks = [...(($portal ?? null) ? [['Zum Mitgliederportal', $portal]] : []), ...($links ?? [])])
                        @if ($alleLinks !== [])
                            <br>@foreach ($alleLinks as [$text, $adresse])<a href="{{ $adresse }}" style="color: #52525b;">{{ $text }}</a>@if (! $loop->last) · @endif @endforeach
                        @endif
                    </td></tr></table>
                </td></tr>
            </table>
        </td></tr>
    </table>
</body>
</html>

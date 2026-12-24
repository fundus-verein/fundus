<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

/** Rohe Mails für Tests, so wie ein Mail-Server sie liefert (Zeilenende CRLF). */
final class Testmail
{
    /** Eine kleine, echte PDF-Datei (finfo erkennt sie am Inhalt) */
    public const string PDF = "%PDF-1.4\n% Rechnung 42\n%%EOF\n";

    /**
     * @param  array<string, string>  $kopf  zusätzliche Kopfzeilen, z. B. 'In-Reply-To' => '<a@b>'
     * @param  list<array{name: string, typ: string, inhalt: string, eingebettet?: bool}>  $anlagen
     */
    public static function roh(
        string $von = 'Anna Müller <anna@example.org>',
        string $betreff = 'Rechnung Dezember',
        ?string $messageId = '<m1@example.org>',
        string $text = 'Guten Tag, anbei die Rechnung.',
        array $anlagen = [],
        array $kopf = [],
    ): string {
        $zeilen = [
            'From: '.self::kodiert($von),
            'To: verein@fundus.test',
            'Subject: =?UTF-8?B?'.base64_encode($betreff).'?=',
            'Date: Wed, 18 Nov 2026 10:00:00 +0100',
            'MIME-Version: 1.0',
        ];
        if ($messageId !== null) {
            $zeilen[] = 'Message-ID: '.$messageId;
        }
        foreach ($kopf as $name => $wert) {
            $zeilen[] = $name.': '.$wert;
        }

        if ($anlagen === []) {
            return implode("\r\n", [...$zeilen, 'Content-Type: text/plain; charset=utf-8', 'Content-Transfer-Encoding: base64', '', chunk_split(base64_encode($text))]);
        }

        $teile = ['--GRENZE', 'Content-Type: text/plain; charset=utf-8', 'Content-Transfer-Encoding: base64', '', chunk_split(base64_encode($text))];
        foreach ($anlagen as $anlage) {
            $art = ($anlage['eingebettet'] ?? false) ? 'inline' : 'attachment';
            array_push(
                $teile,
                '--GRENZE',
                'Content-Type: '.$anlage['typ'].'; name="'.$anlage['name'].'"',
                'Content-Disposition: '.$art.'; filename="'.$anlage['name'].'"',
                'Content-Transfer-Encoding: base64',
                '',
                chunk_split(base64_encode($anlage['inhalt'])),
            );
        }
        $teile[] = '--GRENZE--';

        return implode("\r\n", [...$zeilen, 'Content-Type: multipart/mixed; boundary="GRENZE"', '', ...$teile, '']);
    }

    /** Ein Zustellbericht nach RFC 3464, wie Postfix und Exim ihn schicken (Original als Kopfzeilen angehängt) */
    public static function zustellbericht(string $urspruenglicheId, string $empfaenger, string $status = '5.1.1', string $aktion = 'failed', string $von = 'Mail Delivery System <MAILER-DAEMON@mx.example.net>'): string
    {
        return implode("\r\n", [
            'From: '.$von,
            'To: verein@fundus.test',
            'Subject: Undelivered Mail Returned to Sender',
            'Date: Wed, 18 Nov 2026 10:05:00 +0100',
            'Message-ID: <bericht-'.md5($urspruenglicheId.$empfaenger.$status.$aktion).'@mx.example.net>',
            'Auto-Submitted: auto-replied',
            'MIME-Version: 1.0',
            'Content-Type: multipart/report; report-type=delivery-status; boundary="BERICHT"',
            '',
            '--BERICHT',
            'Content-Type: text/plain; charset=utf-8',
            '',
            'Die Nachricht konnte nicht zugestellt werden.',
            '--BERICHT',
            'Content-Type: message/delivery-status',
            '',
            'Reporting-MTA: dns; mx.example.net',
            '',
            'Final-Recipient: rfc822; '.$empfaenger,
            'Action: '.$aktion,
            'Status: '.$status,
            'Diagnostic-Code: smtp; 550 5.1.1 User unknown',
            '',
            '--BERICHT',
            'Content-Type: text/rfc822-headers',
            '',
            'Message-ID: <'.$urspruenglicheId.'>',
            'From: verein@fundus.test',
            'To: '.$empfaenger,
            'Subject: Einladung',
            '',
            '--BERICHT--',
            '',
        ]);
    }

    /** „Anna Müller <a@b>“ mit Umlauten als MIME-Wort, wie Mailprogramme es senden */
    private static function kodiert(string $von): string
    {
        if (preg_match('/^(.*?)\s*<(.+)>$/', $von, $m) !== 1) {
            return $von;
        }

        return '=?UTF-8?B?'.base64_encode($m[1]).'?= <'.$m[2].'>';
    }
}

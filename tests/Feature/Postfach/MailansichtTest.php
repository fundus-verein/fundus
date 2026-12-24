<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Postfach\Mailansicht;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Mails gesichert ansehen (Fachkonzept 11.6, TOMs): HTML bereinigen, Rückläufer mit Original. Daten erfunden. */
final class MailansichtTest extends TestCase
{
    /** Ein 1×1-PNG als eingebettetes Bild */
    private const string PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public static function htmlMail(): string
    {
        $html = '<html><head><style>p{color:red}</style><script>alert(1)</script></head><body>'
            .'<p onclick="boese()">Hallo <b>Verein</b></p>'
            .'<img src="cid:logo@example.org" alt="Logo"><img src="https://zaehler.example.net/p.gif">'
            .'<a href="javascript:alert(2)">klick</a> <a href="https://example.org/info">Info</a>'
            .'<form action="https://example.net"><input name="kennwort"></form><iframe src="https://example.net"></iframe>'
            .'</body></html>';

        return implode("\r\n", [
            'From: =?UTF-8?B?'.base64_encode('Jörg Beispiel').'?= <joerg@example.org>',
            'To: verein@fundus.test',
            'Cc: kasse@fundus.test',
            'Subject: =?UTF-8?B?'.base64_encode('Frage zum Beitrag').'?=',
            'Date: Wed, 18 Nov 2026 10:00:00 +0100',
            'Message-ID: <html1@example.org>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="AUSSEN"',
            '',
            '--AUSSEN',
            'Content-Type: multipart/related; boundary="REL"',
            '',
            '--REL',
            'Content-Type: text/html; charset=utf-8',
            'Content-Transfer-Encoding: base64',
            '',
            chunk_split(base64_encode($html)),
            '--REL',
            'Content-Type: image/png',
            'Content-ID: <logo@example.org>',
            'Content-Disposition: inline; filename="logo.png"',
            'Content-Transfer-Encoding: base64',
            '',
            self::PNG,
            '--REL--',
            '--AUSSEN',
            'Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document; name="antrag.docx"',
            'Content-Disposition: attachment; filename="antrag.docx"',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode('WORD-INHALT'),
            '--AUSSEN--',
            '',
        ]);
    }

    /** Rückläufer mit der vollständigen Originalmail (message/rfc822), wie viele Server ihn schicken */
    public static function ruecklaeuferMitOriginal(string $urspruenglicheId = 'abc123@fundus.test', string $empfaenger = 'eva@example.org'): string
    {
        $original = implode("\r\n", [
            'From: Förderverein <verein@fundus.test>',
            'To: '.$empfaenger,
            'Subject: Einladung zur Versammlung',
            'Date: Wed, 18 Nov 2026 09:00:00 +0100',
            'Message-ID: <'.$urspruenglicheId.'>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="ORIG"',
            '',
            '--ORIG',
            'Content-Type: text/html; charset=utf-8',
            '',
            '<p>Liebe Eva, wir laden ein.</p>',
            '--ORIG',
            'Content-Type: application/pdf; name="tagesordnung.pdf"',
            'Content-Disposition: attachment; filename="tagesordnung.pdf"',
            'Content-Transfer-Encoding: base64',
            '',
            base64_encode(Testmail::PDF),
            '--ORIG--',
        ]);

        return implode("\r\n", [
            'From: Mail Delivery System <MAILER-DAEMON@mx.example.net>',
            'To: verein@fundus.test',
            'Subject: Undelivered Mail Returned to Sender',
            'Date: Wed, 18 Nov 2026 10:05:00 +0100',
            'Message-ID: <bericht-voll@mx.example.net>',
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
            'Action: failed',
            'Status: 5.1.1',
            'Diagnostic-Code: smtp; 550 5.1.1 User unknown',
            '',
            '--BERICHT',
            'Content-Type: message/rfc822',
            '',
            $original,
            '',
            '--BERICHT--',
            '',
        ]);
    }

    #[Test]
    public function html_wird_bereinigt_und_eingebettete_bilder_bleiben(): void
    {
        $inhalt = app(Mailansicht::class)->lesen(self::htmlMail());

        $this->assertSame('Jörg Beispiel <joerg@example.org>', $inhalt->kopf['Von']);
        $this->assertSame('kasse@fundus.test', $inhalt->kopf['Kopie']);
        $this->assertSame('Frage zum Beitrag', $inhalt->kopf['Betreff']);
        $this->assertSame('18.11.2026 10:00', $inhalt->kopf['Datum']);

        $html = (string) $inhalt->html;
        $this->assertStringContainsString('<b>Verein</b>', $html);
        foreach (['<script', 'alert(', 'onclick', 'boese', 'zaehler.example.net', 'javascript:', '<form', '<input', '<iframe', 'example.net'] as $verboten) {
            $this->assertStringNotContainsString($verboten, $html, $verboten);
        }
        $this->assertStringContainsString('src="data:image/png;base64,', $html, 'Das eingebettete Logo kommt als data:-Adresse');
        $this->assertStringContainsString('href="https://example.org/info"', $html);
        $this->assertStringContainsString("default-src 'none'; img-src data:", $html, 'Der Rahmen bringt eine eigene CSP mit');
        $this->assertTrue($inhalt->externeBilder);

        // Ohne Textteil: Text aus dem HTML, ohne Skript und Stil
        $this->assertStringContainsString('Hallo Verein', $inhalt->text);
        $this->assertStringNotContainsString('alert', $inhalt->text);
        $this->assertStringNotContainsString('color:red', $inhalt->text);

        $this->assertSame(['logo.png', 'antrag.docx'], array_column($inhalt->anhaenge, 'dateiname'));
        $this->assertSame([true, false], array_column($inhalt->anhaenge, 'eingebettet'));
    }

    #[Test]
    public function ein_ruecklaeufer_zeigt_bericht_und_original(): void
    {
        $inhalt = app(Mailansicht::class)->lesen(self::ruecklaeuferMitOriginal());

        $this->assertSame([[
            'empfaenger' => 'eva@example.org', 'ergebnis' => 'nicht zugestellt', 'status' => '5.1.1', 'grund' => '550 5.1.1 User unknown',
        ]], $inhalt->bericht);
        $this->assertStringContainsString('nicht zugestellt werden', $inhalt->text);
        $this->assertNotNull($inhalt->original);
        $this->assertSame('Einladung zur Versammlung', $inhalt->original->kopf['Betreff']);
        $this->assertStringContainsString('Liebe Eva', (string) $inhalt->original->html);
        $this->assertSame([['pfad' => '2.1', 'dateiname' => 'tagesordnung.pdf']], array_map(
            fn (array $a): array => ['pfad' => $a['pfad'], 'dateiname' => $a['dateiname']], $inhalt->original->anhaenge,
        ));
        // Die Originalmail selbst lässt sich als .eml herunterladen, ihre Anlage auch
        $this->assertSame('mail-2.eml', $inhalt->anhaenge[0]['dateiname']);
        $anlage = app(Mailansicht::class)->anhang(self::ruecklaeuferMitOriginal(), '2.1');
        $this->assertSame(['tagesordnung.pdf', Testmail::PDF], [$anlage['dateiname'] ?? null, $anlage['inhalt'] ?? null]);
    }

    #[Test]
    public function nur_ein_zustellbericht_aus_kopfzeilen(): void
    {
        $inhalt = app(Mailansicht::class)->lesen(Testmail::zustellbericht('abc123@fundus.test', 'eva@example.org', status: '4.2.2', aktion: 'delayed'));

        $this->assertSame('verzögert, der Server versucht es weiter', $inhalt->bericht[0]['ergebnis']);
        $this->assertNull($inhalt->original);
        $this->assertStringContainsString('Message-ID: <abc123@fundus.test>', (string) $inhalt->originalkopf);
        $this->assertSame([], $inhalt->anhaenge, 'Bericht und Kopfzeilen sind keine Anhänge');
    }

    #[Test]
    public function unsinnige_pfade_liefern_keine_anlage(): void
    {
        $ansicht = app(Mailansicht::class);
        foreach (['0', '9', '1.1', 'x', '../1', '2.1.1.1.1'] as $pfad) {
            $this->assertNull($ansicht->anhang(self::htmlMail(), $pfad), $pfad);
        }
        $this->assertSame('WORD-INHALT', $ansicht->anhang(self::htmlMail(), '2')['inhalt'] ?? null);
    }
}

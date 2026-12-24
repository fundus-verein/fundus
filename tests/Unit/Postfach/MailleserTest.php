<?php

declare(strict_types=1);

namespace Tests\Unit\Postfach;

use App\Postfach\Mailleser;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Feature\Postfach\Testmail;

/** Eine rohe Mail lesen (Fachkonzept 11.6): Kopf, Fadenbezug, Anlagen */
final class MailleserTest extends TestCase
{
    #[Test]
    public function kopf_und_umlaute_werden_gelesen(): void
    {
        $mail = (new Mailleser)->lesen(Testmail::roh(von: 'Änne Böhm <Aenne.Boehm@Example.ORG>', betreff: 'Überprüfung der Beiträge'));

        $this->assertSame('m1@example.org', $mail->messageId);
        $this->assertSame('aenne.boehm@example.org', $mail->absenderAdresse, 'Adressen werden klein geschrieben, damit der Vergleich mit den Partnern passt');
        $this->assertSame('Änne Böhm', $mail->absenderName);
        $this->assertSame('Überprüfung der Beiträge', $mail->betreff);
        $this->assertSame('2026-11-18 10:00', $mail->gesendetAm?->format('Y-m-d H:i'));
        $this->assertNull($mail->inAntwortAuf);
        $this->assertSame([], $mail->referenzen);
        $this->assertSame([], $mail->anhaenge);
    }

    #[Test]
    public function der_faden_kommt_aus_in_reply_to_und_references(): void
    {
        $mail = (new Mailleser)->lesen(Testmail::roh(kopf: ['In-Reply-To' => '<c@x.test>', 'References' => '<a@x.test> <b@x.test> <c@x.test>']));

        $this->assertSame('c@x.test', $mail->inAntwortAuf);
        $this->assertSame(['a@x.test', 'b@x.test', 'c@x.test'], $mail->referenzen);
    }

    #[Test]
    public function fehlt_in_reply_to_gilt_der_letzte_eintrag_von_references(): void
    {
        $mail = (new Mailleser)->lesen(Testmail::roh(kopf: ['References' => '<a@x.test> <b@x.test>']));

        $this->assertSame('b@x.test', $mail->inAntwortAuf);
    }

    #[Test]
    public function ohne_message_id_entsteht_eine_kennung_aus_der_pruefsumme(): void
    {
        $roh = Testmail::roh(messageId: null);

        $this->assertSame('sha256:'.hash('sha256', $roh), (new Mailleser)->lesen($roh)->messageId);
    }

    #[Test]
    public function anlagen_werden_dekodiert(): void
    {
        $mail = (new Mailleser)->lesen(Testmail::roh(anlagen: [
            ['name' => 'rechnung.pdf', 'typ' => 'application/pdf', 'inhalt' => Testmail::PDF],
            ['name' => 'logo.png', 'typ' => 'image/png', 'inhalt' => 'bild', 'eingebettet' => true],
        ]));

        $this->assertCount(2, $mail->anhaenge);
        $this->assertSame('rechnung.pdf', $mail->anhaenge[0]->dateiname);
        $this->assertSame('application/pdf', $mail->anhaenge[0]->mime);
        $this->assertSame(Testmail::PDF, $mail->anhaenge[0]->inhalt);
        $this->assertFalse($mail->anhaenge[0]->eingebettet);
        $this->assertTrue($mail->anhaenge[1]->eingebettet);
    }

    #[Test]
    public function eine_mail_ohne_absender_und_betreff_bricht_nicht(): void
    {
        $mail = (new Mailleser)->lesen("Message-ID: <x@y.test>\r\n\r\nText ohne Kopfzeilen");

        $this->assertNull($mail->absenderAdresse);
        $this->assertSame('', $mail->betreff);
        $this->assertNull($mail->gesendetAm);
    }

    /** Fuzzing 30.11.2026 (F2): Diese Köpfe ließen das Speichern scheitern; die Mail kam nie in Fundus */
    #[Test]
    public function unbrauchbares_datum_fehlt_statt_die_mail_zu_blockieren(): void
    {
        $roh = fn (string $datum): string => "From: a@example.org\r\nMessage-ID: <d@x>\r\nDate: {$datum}\r\n\r\nText";

        $this->assertNull((new Mailleser)->lesen($roh('Sat, 1 Jan 0000 00:00:00 +0000'))->gesendetAm);
        $versetzt = (new Mailleser)->lesen($roh('Sun, 1 Feb 2026 00:00:00 +2027'))->gesendetAm;
        $this->assertSame('2026-01-31 03:33 +00:00', $versetzt?->format('Y-m-d H:i P'), 'derselbe Zeitpunkt, in UTC');
        $this->assertSame('2026-11-18 10:00 +01:00', (new Mailleser)->lesen($roh('Wed, 18 Nov 2026 10:00:00 +0100'))->gesendetAm?->format('Y-m-d H:i P'));
    }

    #[Test]
    public function nul_bytes_fallen_aus_kopf_und_kennungen(): void
    {
        $mail = (new Mailleser)->lesen("From: \"A\0B\" <erika@example.org\0.evil.test>\r\nSubject: a\0b\r\nMessage-ID: <m@\0x>\r\nReferences: <a@b> <c@\0d>\r\n\r\nText");

        $this->assertSame('ab', $mail->betreff);
        $this->assertSame('m@x', $mail->messageId);
        $this->assertSame(['a@b', 'c@d'], $mail->referenzen);
        $this->assertStringNotContainsString("\0", (string) $mail->absenderAdresse.$mail->absenderName);
    }
}

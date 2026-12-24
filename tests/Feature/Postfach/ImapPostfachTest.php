<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Postfach\ImapPostfach;
use App\Postfach\Mailleser;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * Der IMAP-Treiber gegen einen echten Mail-Server (GreenMail, ein Test-Server mit SMTP und IMAP, der
 * jedem Benutzer beim ersten Anmelden ein Postfach anlegt). Mailpit taugt dafür nicht: Es kann nur POP3.
 *
 * In der CI läuft GreenMail als Dienst (.github/workflows/ci.yml). Lokal:
 *
 *     docker run -d -p 3143:3143 -p 3025:3025 -e GREENMAIL_OPTS='-Dgreenmail.setup.test.all -Dgreenmail.hostname=0.0.0.0 -Dgreenmail.auth.disabled' greenmail/standalone
 *     FUNDUS_TEST_IMAP_HOST=127.0.0.1 php artisan test tests/Feature/Postfach/ImapPostfachTest.php
 *
 * Ohne FUNDUS_TEST_IMAP_HOST gibt es keinen Server, gegen den man testen könnte; dann entfällt der Test
 * (wie der Git-Test im Docker-Image).
 */
final class ImapPostfachTest extends TestCase
{
    private string $benutzer;

    protected function setUp(): void
    {
        parent::setUp();
        if (! is_string(getenv('FUNDUS_TEST_IMAP_HOST')) || getenv('FUNDUS_TEST_IMAP_HOST') === '') {
            $this->markTestSkipped('Kein Test-Mailserver (FUNDUS_TEST_IMAP_HOST nicht gesetzt).');
        }
        // Eigenes Postfach je Test, damit parallele Läufe sich nicht in die Quere kommen
        $this->benutzer = 'test'.bin2hex(random_bytes(4));
    }

    private function postfach(): ImapPostfach
    {
        return new ImapPostfach(
            (string) getenv('FUNDUS_TEST_IMAP_HOST'), (int) (getenv('FUNDUS_TEST_IMAP_PORT') ?: 3143),
            'keine', false, $this->benutzer.'@fundus.test', 'geheim', 'INBOX', 'uebernommen',
        );
    }

    private function einliefern(string $betreff, string $text = 'Hallo äöü'): void
    {
        // Nur die Hilfsverbindung zum Test-Mailserver: GreenMail bietet seit 2.1.18 STARTTLS mit selbst signiertem
        // Zertifikat an, Symfony Mailer schaltet dann von selbst auf TLS und scheitert an der Zertifikatsprüfung.
        // Geprüft wird hier der IMAP-Abruf, nicht der Versand; Fundus selbst prüft Zertifikate weiter.
        $transport = Transport::fromDsn('smtp://'.getenv('FUNDUS_TEST_IMAP_HOST').':'.(getenv('FUNDUS_TEST_SMTP_PORT') ?: 3025).'?auto_tls=false');
        (new Mailer($transport))->send(
            (new Email)->from('anna@example.org')->to($this->benutzer.'@fundus.test')->subject($betreff)->text($text),
        );
    }

    #[Test]
    public function mails_holen_verschieben_und_nach_der_frist_loeschen(): void
    {
        $this->einliefern('Erste');
        $this->einliefern('Zweite');
        $postfach = $this->postfach();

        $uids = $postfach->eingang();
        $this->assertCount(2, $uids);
        $this->assertGreaterThan(0, $postfach->uidValidity());
        $this->assertGreaterThan(0, $postfach->groesse($uids[0]));

        // Die ganze Mail kommt an, mit Kopf, Betreff und Absender
        $roh = $postfach->holen($uids[0]);
        $this->assertStringContainsString('Subject: Erste', $roh);
        $mail = (new Mailleser)->lesen($roh);
        $this->assertSame('anna@example.org', $mail->absenderAdresse);
        $this->assertSame('Erste', $mail->betreff);

        // Verschieben legt den Ordner „übernommen“ an und räumt den Eingang
        $postfach->uebernehmen($uids[0]);
        $this->assertSame([$uids[1]], $postfach->eingang());

        // Der Stichtag liegt vor der Mail: nichts wird gelöscht. Danach liegt er in der Zukunft: sie geht.
        $this->assertSame(0, $postfach->aufraeumen(new \DateTimeImmutable('2020-01-01')));
        $this->assertSame(1, $postfach->aufraeumen(new \DateTimeImmutable('+2 days')));
        $this->assertSame(0, $postfach->aufraeumen(new \DateTimeImmutable('+2 days')));
        $postfach->schliessen();
    }

    #[Test]
    public function aufraeumen_ohne_ordner_uebernommen_tut_nichts(): void
    {
        $postfach = $this->postfach();

        $this->assertSame(0, $postfach->aufraeumen(new \DateTimeImmutable('+2 days')));
        $postfach->schliessen();
    }

    #[Test]
    public function gesendete_mail_im_ordner_gesendet_ablegen(): void
    {
        $roh = "From: verein@example.org\r\nTo: eva@example.org\r\nSubject: Kopie\r\nMessage-ID: <kopie-1@fundus.test>\r\n\r\nHallo Eva\r\n";

        // Ohne eingestellten Namen und ohne passenden Ordner gibt es keinen Gesendet-Ordner
        $postfach = $this->postfach();
        $this->assertNull($postfach->gesendetOrdner());
        $postfach->schliessen();

        // Eingestellter Name: Der Ordner wird angelegt, die Mail liegt danach darin
        $postfach = new ImapPostfach(
            (string) getenv('FUNDUS_TEST_IMAP_HOST'), (int) (getenv('FUNDUS_TEST_IMAP_PORT') ?: 3143),
            'keine', false, $this->benutzer.'@fundus.test', 'geheim', 'INBOX', 'uebernommen', 'Gesendet',
        );
        $this->assertSame('Gesendet', $postfach->gesendetAblegen($roh, new \DateTimeImmutable('2026-05-04 10:00:00+02:00')));
        $postfach->schliessen();

        // Jetzt findet auch die Suche nach dem üblichen Namen den Ordner, und die Mail ist darin
        $postfach = $this->postfach();
        $this->assertSame('Gesendet', $postfach->gesendetOrdner());
        $this->assertSame('Gesendet', $postfach->gesendetAblegen($roh, new \DateTimeImmutable));
        $postfach->schliessen();
        $lesen = new ImapPostfach(
            (string) getenv('FUNDUS_TEST_IMAP_HOST'), (int) (getenv('FUNDUS_TEST_IMAP_PORT') ?: 3143),
            'keine', false, $this->benutzer.'@fundus.test', 'geheim', 'Gesendet', 'uebernommen',
        );
        $uids = $lesen->eingang();
        $this->assertCount(2, $uids);
        $this->assertStringContainsString('Subject: Kopie', $lesen->holen($uids[0]));
        $lesen->schliessen();
    }

    #[Test]
    public function ein_nicht_erreichbarer_server_wirft_einen_fehler(): void
    {
        $postfach = new ImapPostfach((string) getenv('FUNDUS_TEST_IMAP_HOST'), 1, 'keine', false, 'x', 'y', 'INBOX', 'uebernommen');

        $this->expectException(\Throwable::class);
        $postfach->eingang();
    }
}

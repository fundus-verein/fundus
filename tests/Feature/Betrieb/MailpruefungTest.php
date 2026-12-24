<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Betrieb\Mailpruefung;
use App\Filament\Seiten\Verwaltung\Einrichtungsassistent as Seite;
use App\Models\User;
use App\Postfach\Postfachtreiber;
use App\Zugang\Ersteinrichtung;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Tests\Feature\Postfach\SpeicherPostfach;
use Tests\TestCase;

/** „Mail-Verbindung testen“ im Einrichtungsassistenten (19.11.2026). Daten erfunden. */
final class MailpruefungTest extends TestCase
{
    use DatabaseTransactions;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->admin = app(Ersteinrichtung::class)->einrichten('Lena Brandt', 'lena@example.org', 'ein-langes-kennwort')['administrator'];
    }

    /** @return list<Email> */
    private function postausgang(): array
    {
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        return array_values(array_map(fn ($m): Email => $m->getOriginalMessage(), iterator_to_array($transport->messages())));
    }

    #[Test]
    public function ohne_einrichtung_meldet_die_pruefung_aus_statt_fehler(): void
    {
        config(['mail.default' => 'log', 'postfach.host' => null]);

        $this->assertSame(Mailpruefung::AUS, app(Mailpruefung::class)->versand()['status']);
        $this->assertSame(Mailpruefung::AUS, app(Mailpruefung::class)->postfach()['status']);
    }

    #[Test]
    public function die_pruefung_nennt_den_ordner_fuer_kopien_gesendeter_mails(): void
    {
        $postfach = new SpeicherPostfach;
        $this->app->instance(Postfachtreiber::class, $postfach);
        config(['postfach.host' => 'imap.example.org', 'postfach.gesendet_ablegen' => true]);

        $ergebnis = app(Mailpruefung::class)->postfach();
        $this->assertSame(Mailpruefung::OK, $ergebnis['status']);
        $this->assertStringContainsString('Kopien gesendeter Mails gehen nach „Sent“', $ergebnis['text']);

        // Kein Gesendet-Ordner: Das fällt hier auf, nicht erst bei der ersten Mail
        $postfach->ordnerGesendet = null;
        $ergebnis = app(Mailpruefung::class)->postfach();
        $this->assertSame(Mailpruefung::FEHLER, $ergebnis['status']);
        $this->assertStringContainsString('POSTFACH_ORDNER_GESENDET', $ergebnis['text']);

        config(['postfach.gesendet_ablegen' => false]);
        $this->assertStringContainsString('ausgeschaltet', app(Mailpruefung::class)->postfach()['text']);
    }

    #[Test]
    public function nicht_erreichbarer_smtp_server_ist_ein_fehler_ohne_kennwort_in_der_meldung(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1, 'mail.mailers.smtp.password' => 'geheim-123']);
        app('mail.manager')->forgetMailers();

        $ergebnis = app(Mailpruefung::class)->versand();

        $this->assertSame(Mailpruefung::FEHLER, $ergebnis['status']);
        $this->assertStringNotContainsString('geheim-123', $ergebnis['text']);
    }

    #[Test]
    public function testmail_geht_nur_an_die_eigene_adresse(): void
    {
        $ergebnis = app(Mailpruefung::class)->testmail($this->admin);

        // Im Test schreibt der Mailer „array“ nur mit: gemeldet als „nicht eingerichtet“, aber die Mail ist sichtbar
        $this->assertSame(Mailpruefung::AUS, $ergebnis['status']);
        $mails = $this->postausgang();
        $this->assertCount(1, $mails);
        $this->assertSame(['lena@example.org'], array_map(fn ($a): string => $a->getAddress(), $mails[0]->getTo()));
        $this->assertSame([], $mails[0]->getCc());
        $this->assertSame([], $mails[0]->getBcc());
    }

    #[Test]
    public function knopf_im_assistenten_prueft_und_schickt_die_testmail_an_mich(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(Seite::class)
            ->assertSee('Verbindung testen')
            ->mountAction('mailTesten')
            ->fillForm(['testmail' => true], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertNotified();

        // Der Test läuft mit dem Mailer „array“: keine Verbindungsprüfung, aber die Testmail geht an mich
        $mails = $this->postausgang();
        $this->assertCount(1, $mails);
        $this->assertSame('lena@example.org', $mails[0]->getTo()[0]->getAddress());
    }
}

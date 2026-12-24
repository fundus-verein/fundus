<?php

declare(strict_types=1);

namespace Tests\Feature\Kommunikation;

use App\Formulare\Formulareingaenge;
use App\Formulare\Mitgliedsantragsformular;
use App\Jobs\SystemnachrichtSenden;
use App\Kommunikation\Systemnachricht;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Systemmails außerhalb der Aussendungen (App\Kommunikation\Systemnachricht). */
final class SystemnachrichtTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung);
            app(Vereinsparameter::class)->festlegen('verein.name', '2026-01-01', 'Förderverein Beispielschule', grundlage: 'Satzung § 1', heute: '2026-01-01');
        });
    }

    #[Test]
    public function der_formulareingang_bleibt_bei_gestoertem_mailserver_ohne_fehlerseite_und_die_mail_kommt_spaeter(): void
    {
        // Vorher: Mail::send (heute Mail::html mit Rahmen) direkt nach dem Speichern, eine Störung wurde zur Fehlerseite (Analyse 20.11.2026)
        Queue::fake();
        Mail::shouldReceive('html')->never();

        $angelegt = app(Formulareingaenge::class)->einreichen(Mitgliedsantragsformular::ART, 'eva@example.org', ['vorname' => 'Eva'], Mitgliedsantragsformular::FASSUNG);

        $this->assertTrue($angelegt);
        Queue::assertPushed(SystemnachrichtSenden::class, fn (SystemnachrichtSenden $job): bool => $job->an === 'eva@example.org'
            && $job->betreff === 'Bitte bestätigen Sie Ihre E-Mail-Adresse (Mitgliedsantrag) – Förderverein Beispielschule'
            && $job->daten['verein'] === 'Förderverein Beispielschule'
            && str_contains((string) $job->daten['link'], '/')
            // Bestätigungslinks mit Vorrang (27.11.2026)
            && $job->queue === Systemnachricht::EILIG);
    }

    #[Test]
    public function der_auftrag_wirft_bei_einer_stoerung_damit_die_warteschlange_wiederholt(): void
    {
        Mail::shouldReceive('html')->once()->andThrow(new TransportException('Verbindung abgelehnt'));
        $job = new SystemnachrichtSenden('eva@example.org', 'Betreff', 'portal.mail.mehrdeutig', ['verein' => 'X']);

        $this->assertSame(5, $job->tries);
        $this->expectException(TransportException::class);
        $job->handle();
    }

    #[Test]
    public function sofort_meldet_eine_stoerung_als_false_statt_zu_werfen(): void
    {
        Mail::shouldReceive('html')->once()->andThrow(new TransportException('Verbindung abgelehnt'));

        $this->assertFalse(app(Systemnachricht::class)->sofort('eva@example.org', 'Betreff', 'portal.mail.mehrdeutig'));
    }

    #[Test]
    public function ohne_vereinsnamen_steht_der_name_der_installation_im_betreff(): void
    {
        Kontextpflicht::testaufbau(fn () => DB::table('parameter_wert')->where('schluessel', 'verein.name')->delete());
        config(['app.name' => 'Fundus Test']);
        Queue::fake();

        app(Systemnachricht::class)->senden('eva@example.org', 'Hallo', 'portal.mail.mehrdeutig');

        Queue::assertPushed(SystemnachrichtSenden::class, fn (SystemnachrichtSenden $job): bool => $job->betreff === 'Hallo – Fundus Test');
    }

    #[Test]
    public function senden_nimmt_die_normale_warteschlange_und_eilig_die_eilige(): void
    {
        Queue::fake();

        app(Systemnachricht::class)->senden('eva@example.org', 'Zusammenfassung', 'portal.mail.mehrdeutig');
        app(Systemnachricht::class)->eilig('eva@example.org', 'Anmeldelink', 'portal.mail.mehrdeutig');

        Queue::assertPushed(SystemnachrichtSenden::class, fn (SystemnachrichtSenden $job): bool => str_starts_with($job->betreff, 'Zusammenfassung') && $job->queue === null);
        Queue::assertPushedOn(Systemnachricht::EILIG, SystemnachrichtSenden::class, fn (SystemnachrichtSenden $job): bool => str_starts_with($job->betreff, 'Anmeldelink'));
    }
}

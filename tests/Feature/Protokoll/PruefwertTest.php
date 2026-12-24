<?php

declare(strict_types=1);

namespace Tests\Feature\Protokoll;

use App\Console\Commands\ProtokollPruefen;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Täglicher Prüfwert des Änderungsprotokolls an Vorsitz und Kassenprüfung (Fachkonzept 5.3, E-05). Daten erfunden. */
final class PruefwertTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    #[Test]
    public function pruefwert_geht_an_vorsitz_und_kassenpruefung(): void
    {
        config(['mail.default' => 'array']);
        $vorsitz = $this->konto('Vera Vorsitz');
        $this->aktiveRolle($vorsitz, Rolle::Vorsitz);
        $pruefung = $this->konto('Paul Pruefer');
        $this->aktiveRolle($pruefung, Rolle::Kassenpruefung, bezug: '[2026-01-01,2027-01-01)');
        $this->aktiveRolle($this->konto('Kai Kasse'), Rolle::Kasse);

        $this->befehl('fundus:protokoll-pruefen', ['--melden' => true])
            ->expectsOutputToContain('Änderungsprotokoll intakt')
            ->expectsOutputToContain('gemeldet an 2')
            ->assertSuccessful();

        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $an = [];
        foreach ($transport->messages() as $nachricht) {
            $mail = $nachricht->getOriginalMessage();
            $this->assertInstanceOf(Email::class, $mail);
            $an[] = $mail->getTo()[0]->getAddress();
            $this->assertStringContainsString('Prüfwert des Änderungsprotokolls', (string) $mail->getSubject());
            $this->assertStringContainsString('intakt', (string) $mail->getHtmlBody());
        }
        sort($an);
        $erwartet = [$vorsitz->email, $pruefung->email];
        sort($erwartet);
        $this->assertSame($erwartet, $an);
    }

    #[Test]
    public function ohne_melden_keine_mail(): void
    {
        config(['mail.default' => 'array']);
        $this->aktiveRolle($this->konto('Vera Vorsitz'), Rolle::Vorsitz);
        $this->befehl('fundus:protokoll-pruefen')->assertSuccessful();

        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);
        $this->assertCount(0, $transport->messages());
    }

    #[Test]
    public function zeitplan_enthaelt_pruefwert_nachkontrolle_und_versandnetz(): void
    {
        $befehle = collect(Schedule::events())->map(fn ($e): string => (string) $e->command)->implode("\n");

        $this->assertStringContainsString('fundus:protokoll-pruefen --melden', $befehle);
        $this->assertStringContainsString('fundus:nachkontrolle-melden', $befehle);
        $this->assertStringContainsString('fundus:nachrichten-versenden --nur-anstossen', $befehle);
    }

    #[Test]
    public function abgeschaltet_wird_nichts_gemeldet(): void
    {
        config(['mail.default' => 'array']);
        $this->travelTo('2026-11-17 06:15:00');
        $this->aktiveRolle($this->konto('Vera Vorsitz'), Rolle::Vorsitz);
        app(Vereinsparameter::class)->festlegen('protokoll.pruefwert_melden', '2026-11-17', false, heute: '2026-11-17');

        $this->befehl('fundus:protokoll-pruefen', ['--melden' => true])
            ->expectsOutputToContain('nicht gemeldet')
            ->assertSuccessful();
        $this->assertCount(0, $this->postausgang());
    }

    #[Test]
    public function woechentlich_nur_montags_monatlich_nur_am_ersten(): void
    {
        $this->assertTrue(ProtokollPruefen::faellig('täglich', new \DateTimeImmutable('2026-11-18')));
        $this->assertTrue(ProtokollPruefen::faellig('wöchentlich', new \DateTimeImmutable('2026-11-16')));
        $this->assertFalse(ProtokollPruefen::faellig('wöchentlich', new \DateTimeImmutable('2026-11-17')));
        $this->assertTrue(ProtokollPruefen::faellig('monatlich', new \DateTimeImmutable('2026-12-01')));
        $this->assertFalse(ProtokollPruefen::faellig('monatlich', new \DateTimeImmutable('2026-12-02')));

        // Dienstag, Takt wöchentlich: kein Versand
        config(['mail.default' => 'array']);
        $this->travelTo('2026-11-17 06:15:00');
        $this->aktiveRolle($this->konto('Vera Vorsitz'), Rolle::Vorsitz);
        app(Vereinsparameter::class)->festlegen('protokoll.pruefwert_intervall', '2026-11-17', 'wöchentlich', heute: '2026-11-17');
        $this->befehl('fundus:protokoll-pruefen', ['--melden' => true])
            ->expectsOutputToContain('kein Meldetag')
            ->assertSuccessful();
        $this->assertCount(0, $this->postausgang());
    }

    #[Test]
    public function ablage_im_dokumentenarchiv_statt_mail(): void
    {
        config(['mail.default' => 'array']);
        $this->travelTo('2026-11-17 06:15:00');
        $this->aktiveRolle($this->konto('Vera Vorsitz'), Rolle::Vorsitz);
        app(Vereinsparameter::class)->festlegen('protokoll.pruefwert_weg', '2026-11-17', [ProtokollPruefen::WEG_ARCHIV], heute: '2026-11-17');

        $this->befehl('fundus:protokoll-pruefen', ['--melden' => true])
            ->expectsOutputToContain('Prüfwert im Dokumentenarchiv abgelegt')
            ->assertSuccessful();

        $this->assertCount(0, $this->postausgang());
        $dokument = DB::table('dokument')->where('dokumentklasse', 'pruefwert')->first();
        $this->assertNotNull($dokument);
        $this->assertSame('Prüfwert des Änderungsprotokolls vom 17.11.2026', $dokument->titel);
        $this->assertSame('System', $dokument->eingangsweg);
    }

    /** @return list<Email> */
    private function postausgang(): array
    {
        $transport = app('mailer')->getSymfonyTransport();
        $this->assertInstanceOf(ArrayTransport::class, $transport);

        return array_values(array_map(fn ($m) => $m->getOriginalMessage(), $transport->messages()->all()));
    }

    /** @param  array<string, mixed>  $parameter */
    private function befehl(string $befehl, array $parameter = []): PendingCommand
    {
        $lauf = $this->artisan($befehl, $parameter);
        $this->assertInstanceOf(PendingCommand::class, $lauf);

        return $lauf;
    }
}

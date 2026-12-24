<?php

declare(strict_types=1);

namespace Tests\Feature\Freigaben;

use App\Filament\Seiten\Kassenbuch\Nachkontrollliste;
use App\Freigaben\Nachkontrolle;
use App\Models\User;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use App\Zugang\Rollenvergabe;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Nachkontrolle bei abgeschalteter Zweitfreigabe (Fachkonzept 4.2, I64). Daten erfunden. */
final class NachkontrolleTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $admin;

    private User $vorsitz;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array']);
        $this->travelTo('2026-11-17 10:00:00');
        $this->admin = $this->konto('Admin');
        $this->aktiveRolle($this->admin, Rolle::Administrator);
        $this->vorsitz = $this->konto('Vera Vorsitz');
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz);
        app(Vereinsparameter::class)->festlegen('freigabe.rollenvergabe', '2026-11-17', false, heute: '2026-11-17');
    }

    #[Test]
    public function vorgang_ohne_zweitfreigabe_wird_einmal_dem_vorsitz_gemeldet(): void
    {
        $schrift = $this->konto('Sina Schrift');
        $id = app(Rollenvergabe::class)->beantragen($this->admin->id, $schrift->id, Rolle::Schriftfuehrung, '2026-11-17');

        $offen = app(Nachkontrolle::class)->offen();
        $this->assertCount(1, $offen);
        $this->assertSame(['rollenvergabe', $id], [$offen[0]->art, (int) $offen[0]->vorgang_id]);
        $this->assertStringContainsString('Sina Schrift', $offen[0]->eckdaten);

        $this->befehl('fundus:nachkontrolle-melden')->assertSuccessful();

        $mails = $this->postausgang();
        $this->assertCount(1, $mails);
        $this->assertSame($this->vorsitz->email, $mails[0]->getTo()[0]->getAddress());
        $this->assertStringContainsString('Rollenvergabe ohne Zweitfreigabe', (string) $mails[0]->getSubject());
        $this->assertStringContainsString('Admin', (string) $mails[0]->getHtmlBody());

        $meldung = DB::table('nachkontrolle_ereignis')->where(['art' => 'rollenvergabe', 'vorgang_id' => $id])->first();
        $this->assertNotNull($meldung);
        $this->assertStringContainsString($this->vorsitz->email, $meldung->empfaenger);
        $this->assertSame([], app(Nachkontrolle::class)->offen());

        // Ein zweiter Lauf meldet nichts doppelt
        $this->befehl('fundus:nachkontrolle-melden')->assertSuccessful();
        $this->assertCount(1, $this->postausgang());
    }

    #[Test]
    public function wer_selbst_empfaenger_ist_bekommt_keine_meldung_sondern_die_stellvertretung(): void
    {
        $stellv = $this->konto('Stefan Stellv');
        $this->aktiveRolle($stellv, Rolle::StellvVorsitz);

        $this->assertSame([$stellv->id], array_map(fn (object $k): int => $k->id,
            app(Nachkontrolle::class)->empfaenger($this->vorsitz->id, '2026-11-17')));
        $this->assertSame([$this->vorsitz->id], array_map(fn (object $k): int => $k->id,
            app(Nachkontrolle::class)->empfaenger($this->admin->id, '2026-11-17')));
    }

    #[Test]
    public function ohne_empfaenger_bleibt_der_vorgang_offen(): void
    {
        // Empfänger Kassenprüfung, aber niemand hat die Rolle, und eine Stellvertretung gibt es auch nicht
        app(Vereinsparameter::class)->festlegen('freigabe.nachkontrolle_empfaenger', '2026-11-17', 'Kassenprüfung', heute: '2026-11-17');
        app(Rollenvergabe::class)->beantragen($this->admin->id, $this->konto('Sina Schrift')->id, Rolle::Schriftfuehrung, '2026-11-17');

        $this->assertSame(0, app(Nachkontrolle::class)->melden());
        $this->assertCount(1, app(Nachkontrolle::class)->offen());
    }

    #[Test]
    public function liste_nur_mit_recht_nachkontrolle_sehen(): void
    {
        app(Rollenvergabe::class)->beantragen($this->admin->id, $this->konto('Sina Schrift')->id, Rolle::Schriftfuehrung, '2026-11-17');

        $this->actingAs($this->mitZweitemFaktor($this->admin));
        $this->assertFalse(Nachkontrollliste::canAccess());

        $this->actingAs($this->mitZweitemFaktor($this->vorsitz));
        $this->assertTrue(Nachkontrollliste::canAccess());
        Livewire::test(Nachkontrollliste::class)
            ->call('loadTable')
            ->assertSee('Rollenvergabe')
            ->assertSee('Sina Schrift')
            ->assertSee('noch nicht');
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

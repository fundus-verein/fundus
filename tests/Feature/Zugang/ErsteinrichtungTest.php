<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Einrichtung\Betriebsphase;
use App\Models\User;
use App\Zugang\Berechtigungen;
use App\Zugang\Ersteinrichtung;
use App\Zugang\KennwortNachricht;
use App\Zugang\Recht;
use App\Zugang\Rolle;
use App\Zugang\Rollenvergabe;
use App\Zugang\RollenvergabeNichtMoeglich;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ersteinrichtung auf einer leeren Installation (I65). Alle Tests rollen ihre Daten zurück,
 * deshalb ist die Tabelle der Rollenzuweisungen in der Testdatenbank leer.
 */
final class ErsteinrichtungTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-17 10:00:00');
        $this->assertTrue(app(Ersteinrichtung::class)->moeglich(), 'Die Testdatenbank sollte keine Rollen enthalten.');
    }

    #[Test]
    public function administrator_und_vorsitz_koennen_danach_gegenseitig_freigeben(): void
    {
        Notification::fake();
        $e = app(Ersteinrichtung::class)->einrichten(
            'Lena Brandt', 'Lena@Example.org', 'ein-langes-kennwort', 'Thomas Vogt', 'thomas@example.org', '2026-03-15', 'Wahl MV 14.03.2026',
        );
        $admin = $e['administrator'];
        $vorsitz = $e['vorsitz'];
        $this->assertNotNull($vorsitz);
        $this->assertSame('lena@example.org', $admin->email);
        $this->assertSame(Password::RESET_LINK_SENT, $e['link']);
        Notification::assertSentTo($vorsitz, KennwortNachricht::class, function (KennwortNachricht $n): bool {
            return str_contains((string) $n->url, '/verwaltung/password-reset/reset');
        });

        $b = app(Berechtigungen::class);
        $this->assertSame([Rolle::Administrator->value], $b->rollenAm($admin->id, '2026-11-17'));
        $this->assertTrue($b->darf($vorsitz->id, Recht::BenutzerVerwalten, '2026-11-17'));
        $this->assertFalse(app(Ersteinrichtung::class)->moeglich());

        // Bis zur Abnahme richtet der Administrator allein ein (E-38); danach gilt die Zweitfreigabe
        $this->assertTrue(app(Betriebsphase::class)->inEinrichtung());
        app(Betriebsphase::class)->vorlegen($admin->id);
        app(Betriebsphase::class)->abnehmen($vorsitz->id, 'Vorstandsbeschluss 17.11.2026');
        $this->assertFalse(app(Betriebsphase::class)->inEinrichtung());

        // Der Administrator beantragt die Kasse, der Vorsitz gibt frei
        $kasse = User::factory()->create();
        $v = app(Rollenvergabe::class);
        $v->freigeben($v->beantragen($admin->id, $kasse->id, Rolle::Kasse, '2027-01-01'), $vorsitz->id);
        $this->assertTrue($b->darf($kasse->id, Recht::KassenbuchBuchen, '2027-01-01'));

        $vorgaenge = DB::table('aenderungsprotokoll')->where('tabelle', 'rolle_zuweisung')->orderBy('lfd_nr')->pluck('vorgang')->all();
        $this->assertSame(['Ersteinrichtung', 'Ersteinrichtung', 'Rolle beantragen', 'Rolle freigeben'], $vorgaenge);
    }

    #[Test]
    public function administrator_und_vorsitz_sind_zwei_personen(): void
    {
        $this->expectException(RollenvergabeNichtMoeglich::class);
        app(Ersteinrichtung::class)->einrichten('Lena', 'lena@example.org', 'ein-langes-kennwort', 'Lena', 'LENA@example.org', '2026-01-01');
    }

    #[Test]
    public function der_befehl_legt_nur_den_administrator_an(): void
    {
        Notification::fake();
        $befehl = $this->artisan('fundus:ersteinrichtung');
        $this->assertInstanceOf(PendingCommand::class, $befehl);
        $befehl->expectsQuestion('Administrator: Name', 'Lena Brandt')
            ->expectsQuestion('Administrator: E-Mail', 'lena@example.org')
            ->expectsQuestion('Administrator: Kennwort (mindestens 12 Zeichen)', 'ein-langes-kennwort')
            ->expectsQuestion('Kennwort wiederholen', 'ein-langes-kennwort')
            ->expectsQuestion('Grundlage der Einrichtung, z. B. „Vorstandsbeschluss vom …“ (leer lassen geht)', 'Vorstandsbeschluss 17.11.2026')
            ->expectsOutputToContain('in Einrichtung')
            ->assertSuccessful();
        $befehl->run();

        $this->assertSame(1, DB::table('rolle_zuweisung')->where('ersteinrichtung', true)->count());
        $this->assertTrue(app(Betriebsphase::class)->inEinrichtung());
        Notification::assertNothingSent();
    }

    #[Test]
    public function der_befehl_legt_mit_option_auch_den_vorsitz_an(): void
    {
        Notification::fake();
        $befehl = $this->artisan('fundus:ersteinrichtung', ['--mit-vorsitz' => true]);
        $this->assertInstanceOf(PendingCommand::class, $befehl);
        $befehl->expectsQuestion('Administrator: Name', 'Lena Brandt')
            ->expectsQuestion('Administrator: E-Mail', 'lena@example.org')
            ->expectsQuestion('Administrator: Kennwort (mindestens 12 Zeichen)', 'ein-langes-kennwort')
            ->expectsQuestion('Kennwort wiederholen', 'ein-langes-kennwort')
            ->expectsQuestion('Grundlage der Einrichtung, z. B. „Vorstandsbeschluss vom …“ (leer lassen geht)', 'Wahl MV 14.03.2026')
            ->expectsQuestion('Vorsitz: Name', 'Thomas Vogt')
            ->expectsQuestion('Vorsitz: E-Mail (bekommt einen Link zum Kennwort)', 'thomas@example.org')
            ->expectsQuestion('Vorsitz: im Amt seit (JJJJ-MM-TT)', '2026-03-15')
            ->expectsOutputToContain('Der Vorsitz hat einen Link')
            ->assertSuccessful();

        $befehl->run();
        $this->assertSame(2, DB::table('rolle_zuweisung')->where('ersteinrichtung', true)->count());
    }

    #[Test]
    public function der_befehl_fragt_bei_ungueltiger_eingabe_noch_einmal(): void
    {
        // 21.11.2026: Ein halbes „ü“ nach der Rücktaste brach mit SQLSTATE 22021 ab; jetzt fragt der Befehl neu
        $befehl = $this->artisan('fundus:ersteinrichtung');
        $this->assertInstanceOf(PendingCommand::class, $befehl);
        $befehl->expectsQuestion('Administrator: Name', "M\xC3")
            ->expectsOutputToContain('ungültiges Zeichen')
            ->expectsQuestion('Administrator: Name', 'Lena Müller')
            ->expectsQuestion('Administrator: E-Mail', 'keine-adresse')
            ->expectsQuestion('Administrator: E-Mail', 'lena@example.org')
            ->expectsQuestion('Administrator: Kennwort (mindestens 12 Zeichen)', 'kurz')
            ->expectsQuestion('Administrator: Kennwort (mindestens 12 Zeichen)', 'ein-langes-kennwort')
            ->expectsQuestion('Kennwort wiederholen', 'ein-anderes-kennwort')
            ->expectsOutputToContain('stimmen nicht überein')
            ->expectsQuestion('Administrator: Kennwort (mindestens 12 Zeichen)', 'ein-langes-kennwort')
            ->expectsQuestion('Kennwort wiederholen', 'ein-langes-kennwort')
            ->expectsQuestion('Grundlage der Einrichtung, z. B. „Vorstandsbeschluss vom …“ (leer lassen geht)', '')
            ->assertSuccessful();

        $befehl->run();
        $this->assertSame('Lena Müller', DB::table('users')->where('email', 'lena@example.org')->value('name'));
    }
}

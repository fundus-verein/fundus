<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Filament\Seiten\Anmeldung;
use App\Models\User;
use App\Zugang\DemoAnmeldung;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Vereinfachte Anmeldung im Devcontainer (AUTH_DEMO_ANMELDUNG), nie in Produktion */
final class DemoAnmeldungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function ohne_schalter_bleibt_alles_wie_es_ist(): void
    {
        config(['auth.demo_anmeldung' => false]);

        $this->assertFalse(DemoAnmeldung::aktiv());
        $this->assertSame('admin', DemoAnmeldung::email('admin'));
    }

    #[Test]
    public function in_produktion_wirkt_der_schalter_nicht(): void
    {
        config(['auth.demo_anmeldung' => true, 'auth.devcontainer' => true]);
        $this->app->detectEnvironment(fn () => 'production');

        $this->assertFalse(DemoAnmeldung::aktiv());
        $this->assertSame('admin', DemoAnmeldung::email('admin'));
    }

    #[Test]
    public function ausserhalb_des_devcontainers_wirkt_der_schalter_nicht(): void
    {
        config(['auth.demo_anmeldung' => true, 'auth.devcontainer' => false]);

        $this->assertFalse(DemoAnmeldung::aktiv());
        $this->assertSame('admin', DemoAnmeldung::email('admin'));
    }

    #[Test]
    public function mit_schalter_wird_ein_kurzname_zur_demo_adresse(): void
    {
        config(['auth.demo_anmeldung' => true, 'auth.devcontainer' => true]);

        $this->assertTrue(DemoAnmeldung::aktiv());
        $this->assertSame('kasse@demo.fundus.test', DemoAnmeldung::email(' Kasse '));
        $this->assertSame('jemand@example.org', DemoAnmeldung::email('jemand@example.org'));
    }

    #[Test]
    public function anmeldung_mit_kurzname_und_kennwort(): void
    {
        config(['auth.demo_anmeldung' => true, 'auth.devcontainer' => true]);
        $admin = User::factory()->create(['email' => 'admin@demo.fundus.test', 'password' => 'admin']);
        $this->aktiveRolle($admin, Rolle::Administrator);

        Livewire::test(Anmeldung::class)
            ->fillForm(['email' => 'admin', 'password' => 'admin'])
            ->call('authenticate')
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($admin);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Console\Commands\Erststart;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Erweiterungen beim Start (E-06, E-55): fundus_owner darf keine anlegen. Bei einer neuen Datenbank tut das
 * docker/postgres/rollen.sql (über fundus:erststart mit dem Superuser-Kennwort aus .env.owner, in Entwicklung und CI
 * über scripts/datenbank-neu-aufsetzen.sh).
 */
final class ErststartErweiterungenTest extends TestCase
{
    #[Test]
    public function die_datenbank_hat_alle_erweiterungen_die_migrationen_brauchen(): void
    {
        $vorhanden = DB::table('pg_extension')->pluck('extname')->all();

        foreach (Erststart::ERWEITERUNGEN as $erweiterung) {
            $this->assertContains($erweiterung, $vorhanden);
        }
    }

    #[Test]
    public function rollen_sql_legt_dieselben_erweiterungen_an(): void
    {
        $sql = (string) file_get_contents(base_path('docker/postgres/rollen.sql'));

        foreach (Erststart::ERWEITERUNGEN as $erweiterung) {
            $this->assertStringContainsString("CREATE EXTENSION IF NOT EXISTS {$erweiterung} SCHEMA public;", $sql);
        }
    }

    #[Test]
    public function ohne_gueltiges_superuser_kennwort_migriert_der_start_nicht(): void
    {
        config(['database.superuser' => ['username' => 'postgres', 'password' => 'falsch']]);

        $lauf = $this->artisan('fundus:erststart');
        $this->assertInstanceOf(PendingCommand::class, $lauf);
        $lauf->expectsOutputToContain('lehnt das Superuser-Kennwort ab')
            ->assertFailed();
    }
}

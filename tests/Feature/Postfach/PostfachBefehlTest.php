<?php

declare(strict_types=1);

namespace Tests\Feature\Postfach;

use App\Jobs\PostfachAbrufen;
use App\Postfach\Postfachtreiber;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** php artisan fundus:postfach-abrufen und der Job des Zeitplans */
final class PostfachBefehlTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function ohne_zugang_tut_der_befehl_nichts_und_meldet_keinen_fehler(): void
    {
        config(['postfach.host' => null]);

        $befehl = $this->artisan('fundus:postfach-abrufen');
        $this->assertInstanceOf(PendingCommand::class, $befehl);
        $befehl->expectsOutputToContain('nicht eingerichtet')->assertSuccessful()->run();
        $this->assertSame(0, DB::table('postfach_lauf')->count());
    }

    #[Test]
    public function der_befehl_ruft_ab_und_nennt_das_ergebnis(): void
    {
        Storage::fake('dokumente');
        config(['postfach.host' => 'test']);
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh());
        $this->app->instance(Postfachtreiber::class, $postfach);

        $befehl = $this->artisan('fundus:postfach-abrufen');
        $this->assertInstanceOf(PendingCommand::class, $befehl);
        $befehl->expectsOutputToContain('1 neu, 0 schon bekannt, 0 fehlgeschlagen')->assertSuccessful()->run();
    }

    #[Test]
    public function ein_fehler_des_postfachs_macht_den_befehl_rot(): void
    {
        config(['postfach.host' => 'test']);
        $postfach = new SpeicherPostfach;
        $postfach->verbindungScheitert = new \RuntimeException('Zeitüberschreitung');
        $this->app->instance(Postfachtreiber::class, $postfach);

        $befehl = $this->artisan('fundus:postfach-abrufen');
        $this->assertInstanceOf(PendingCommand::class, $befehl);
        $befehl->expectsOutputToContain('Zeitüberschreitung')->assertFailed()->run();
    }

    #[Test]
    public function der_job_ruft_nur_mit_eingerichtetem_zugang_ab(): void
    {
        Storage::fake('dokumente');
        $postfach = new SpeicherPostfach;
        $postfach->hinein(Testmail::roh());
        $this->app->instance(Postfachtreiber::class, $postfach);

        config(['postfach.host' => null]);
        app()->call([new PostfachAbrufen, 'handle']);
        $this->assertSame(0, DB::table('eingangsmail')->count());

        config(['postfach.host' => 'test']);
        app()->call([new PostfachAbrufen, 'handle']);
        $this->assertSame(1, DB::table('eingangsmail')->count());
    }

    #[Test]
    public function der_zeitplan_stellt_den_abruf_alle_fuenf_minuten_ein(): void
    {
        $ereignis = collect(app(Schedule::class)->events())
            ->first(fn ($e): bool => $e->description === 'postfach-abrufen');

        $this->assertNotNull($ereignis);
        $this->assertSame('*/5 * * * *', $ereignis->expression);
    }
}

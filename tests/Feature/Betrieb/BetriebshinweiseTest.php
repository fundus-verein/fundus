<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Betrieb\Betriebshinweise;
use App\Portal\Portalzugang;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Warnungen zu Betriebseinstellungen im Echtbetrieb (Audit 20.11.2026, B-09, B-10) */
final class BetriebshinweiseTest extends TestCase
{
    use DatabaseTransactions;

    private function echtbetrieb(): void
    {
        $this->app->detectEnvironment(fn (): string => 'production');
    }

    protected function tearDown(): void
    {
        $this->app->detectEnvironment(fn (): string => 'testing');
        parent::tearDown();
    }

    #[Test]
    public function ausserhalb_des_echtbetriebs_keine_hinweise(): void
    {
        config(['mail.default' => 'log', 'database.connections.pgsql.host' => 'db.example.org', 'database.connections.pgsql.sslmode' => 'prefer']);
        $this->assertSame([], Betriebshinweise::alle());
    }

    #[Test]
    public function mail_im_log_schliesst_das_portal_und_entfernte_datenbank_braucht_tls(): void
    {
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', '2020-01-01', true, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
        });
        $this->echtbetrieb();
        config(['mail.default' => 'smtp', 'database.connections.pgsql.host' => 'datenbank', 'database.connections.pgsql.sslmode' => 'prefer']);
        $this->assertSame([], Betriebshinweise::alle());
        $this->assertTrue(app(Portalzugang::class)->aktiv());

        config(['mail.default' => 'log']);
        $this->assertStringContainsString('Mitgliederportal bleibt so lange geschlossen', implode(' ', Betriebshinweise::alle()));
        $this->assertFalse(app(Portalzugang::class)->aktiv());

        config(['mail.default' => 'smtp', 'database.connections.pgsql.host' => 'db.example.org']);
        $this->assertStringContainsString('DB_SSLMODE=verify-full', implode(' ', Betriebshinweise::alle()));
        config(['database.connections.pgsql.sslmode' => 'verify-full']);
        $this->assertSame([], Betriebshinweise::alle());
    }
}

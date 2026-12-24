<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Betrieb\Betriebshinweise;
use App\Betrieb\Hintergrunddienst;
use App\Dokumente\Erkennung\KiDienststand;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Streifen „Hintergrunddienst läuft nicht“ (7.12.2026): Lebenszeichen als Dateien im gemeinsamen Volume, ohne
 * Datenbank. Jeder Test hat einen eigenen storage-Ordner, damit parallele Prozesse sich nicht in die Quere kommen.
 */
final class HintergrunddienstTest extends TestCase
{
    use DatabaseTransactions;

    private string $alterSpeicher;

    private string $speicher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->alterSpeicher = $this->app->storagePath();
        $this->speicher = sys_get_temp_dir().'/fundus-hintergrund-'.bin2hex(random_bytes(6));
        $this->app->useStoragePath($this->speicher);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->speicher);
        $this->app->useStoragePath($this->alterSpeicher);
        $this->app->detectEnvironment(fn (): string => 'testing');
        parent::tearDown();
    }

    private function allesMeldet(): void
    {
        app(Hintergrunddienst::class)->zeitplanMelden();
        foreach (Hintergrunddienst::ARBEITER as $queue) {
            event(new Looping('database', $queue));
        }
    }

    #[Test]
    public function ohne_lebenszeichen_meldet_er_eine_stoerung_und_mit_keine(): void
    {
        $this->assertStringContainsString('hat sich noch nicht gemeldet', app(Hintergrunddienst::class)->stoerung()['text'] ?? '');

        $this->allesMeldet();

        $this->assertFileExists($this->speicher.'/app/betrieb/hintergrund.json');
        $this->assertFileExists($this->speicher.'/app/betrieb/warteschlange-eilig-default.lebt');
        $this->assertNull(app(Hintergrunddienst::class)->stoerung());
    }

    #[Test]
    public function ein_stiller_zeitplan_und_eine_stille_warteschlange_fallen_auf(): void
    {
        $this->allesMeldet();
        $dienst = app(Hintergrunddienst::class);

        // Fünf Minuten lassen wir dem Zeitplan, danach steht er
        touch(Hintergrunddienst::zeitplanDatei(), now()->subMinutes(4)->getTimestamp());
        $this->assertNull($dienst->stoerung());
        $vorher = now()->subMinutes(6);
        touch(Hintergrunddienst::zeitplanDatei(), $vorher->getTimestamp());
        $this->assertSame('Der Hintergrunddienst läuft seit '.$vorher->format('H:i').' Uhr nicht. '
            .'E-Mails, Exporte, der Postfachabruf und KI-Lesungen bleiben liegen.', $dienst->stoerung()['text'] ?? null);

        // Ein Arbeiter darf einen langen Auftrag (bis 15 Minuten) abarbeiten, ohne dass der Streifen kommt
        touch(Hintergrunddienst::zeitplanDatei());
        touch(Hintergrunddienst::arbeiterDatei('eilig,default'), now()->subMinutes(16)->getTimestamp());
        $this->assertNull($dienst->stoerung());
        touch(Hintergrunddienst::arbeiterDatei('eilig,default'), now()->subMinutes(21)->getTimestamp());
        $this->assertStringContainsString('Die Warteschlange des Hintergrunddienstes (eilig,default) arbeitet seit', $dienst->stoerung()['text'] ?? '');
    }

    #[Test]
    public function der_ki_stand_des_hintergrunds_kommt_aus_dem_lebenszeichen(): void
    {
        config(['services.mistral.schluessel' => null]);
        $this->assertNull(app(KiDienststand::class)->stand()['hintergrund']);

        app(Hintergrunddienst::class)->zeitplanMelden();

        $hintergrund = app(KiDienststand::class)->stand()['hintergrund'];
        $this->assertNotNull($hintergrund);
        $this->assertFalse($hintergrund['schluessel']);
        $this->assertSame(now()->format('Y-m-d'), substr($hintergrund['zeit'], 0, 10));
    }

    #[Test]
    public function der_streifen_kommt_nur_im_echtbetrieb_und_nennt_die_abhilfe_nur_der_administration(): void
    {
        $this->assertSame([], Betriebshinweise::fuerSeite(true), 'Test-VM und Devcontainer haben oft keinen Hintergrund');

        $this->app->detectEnvironment(fn (): string => 'production');
        config(['mail.default' => 'smtp', 'database.connections.pgsql.host' => 'datenbank']);

        $verwaltung = implode(' ', Betriebshinweise::fuerSeite(true));
        $this->assertStringContainsString('docker compose up -d hintergrund', $verwaltung);
        $andere = implode(' ', Betriebshinweise::fuerSeite(false));
        $this->assertStringContainsString('Bitte die Administration informieren.', $andere);
        $this->assertStringNotContainsString('docker', $andere);

        $this->allesMeldet();
        $this->assertSame([], Betriebshinweise::fuerSeite(true));
        $this->assertSame([], Betriebshinweise::fuerSeite(false));
    }
}

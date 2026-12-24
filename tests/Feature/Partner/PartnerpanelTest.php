<?php

declare(strict_types=1);

namespace Tests\Feature\Partner;

use App\Filament\Seiten\Mitglieder\Adressabgleichliste;
use App\Filament\Seiten\Mitglieder\Dublettenliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Http\Middleware\PartnerEinbetten;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Partneransicht im Seitenpanel über Adressabgleich und Dubletten (30.11.2026). Daten erfunden. */
final class PartnerpanelTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $partner;

    protected function setUp(): void
    {
        parent::setUp();
        $konto = $this->mitZweitemFaktor($this->konto('Panel'));
        $this->aktiveRolle($konto, Rolle::Mitgliederverwaltung, '2020-01-01');
        $this->actingAs($konto);
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Paula', 'nachname' => 'Panel']);
    }

    #[Test]
    public function eingebettet_darf_fundus_die_ansicht_rahmen_sonst_nicht(): void
    {
        $eingebettet = $this->get(PartnerAnsicht::getUrl(['partner' => $this->partner, 'eingebettet' => 1]))->assertOk();
        $this->assertSame('SAMEORIGIN', $eingebettet->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("frame-ancestors 'self'", (string) $eingebettet->headers->get('Content-Security-Policy'));
        // ohne Seitenleiste und Reiter des Bereichs
        $this->assertStringContainsString('.fi-sidebar, .fi-sidebar-close-overlay', (string) $eingebettet->getContent());

        $normal = $this->get(PartnerAnsicht::getUrl(['partner' => $this->partner]))->assertOk();
        $this->assertNull($normal->headers->get('X-Frame-Options'), 'sonst setzt der Webserver DENY');
        $this->assertStringNotContainsString('.fi-sidebar, .fi-sidebar-close-overlay', (string) $normal->getContent());
    }

    #[Test]
    public function die_policy_ist_bis_auf_das_einbetten_die_des_webservers(): void
    {
        preg_match('/\?Content-Security-Policy "([^"]+)"/', (string) file_get_contents(base_path('docker/frankenphp/Caddyfile')), $treffer);
        $this->assertSame(str_replace("frame-ancestors 'none'", "frame-ancestors 'self'", $treffer[1] ?? ''), PartnerEinbetten::CSP);
    }

    #[Test]
    public function die_listen_bringen_das_panel_mit(): void
    {
        foreach ([Adressabgleichliste::class, Dublettenliste::class] as $seite) {
            $this->get($seite::getUrl())->assertOk()->assertSee('data-partnerpanel-liste', false)->assertSee('Ganze Ansicht öffnen');
        }
    }
}

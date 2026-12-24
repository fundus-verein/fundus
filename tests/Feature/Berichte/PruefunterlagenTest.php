<?php

declare(strict_types=1);

namespace Tests\Feature\Berichte;

use App\Ablage\Vereinsexport;
use App\Filament\Seiten\Berichte\Pruefunterlagenseite;
use App\Handbuch\Pruefunterlagen;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Verfahrensdokumentation, VVT und TOMs im System (Fachkonzept 19.1 Regel 5). */
final class PruefunterlagenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function jede_rolle_sieht_nur_ihre_unterlagen(): void
    {
        $this->anmelden(Rolle::Kasse);
        $this->assertSame(['verfahrensdoku'], Pruefunterlagen::erlaubt());
        $this->get(Pruefunterlagenseite::getUrl())->assertOk()->assertSee('Verfahrensdokumentation (GoBD)')->assertDontSee('Technische und organisatorische');
        $this->get(Pruefunterlagenseite::getUrl(['art' => 'toms']))->assertNotFound();

        $this->anmelden(Rolle::Datenschutz);
        $this->assertSame(['vvt', 'toms'], Pruefunterlagen::erlaubt());

        $this->anmelden(Rolle::Administrator);
        $this->assertSame(['verfahrensdoku', 'vvt', 'toms'], Pruefunterlagen::erlaubt());

        $this->anmelden(Rolle::Schriftfuehrung);
        $this->assertFalse(Pruefunterlagenseite::canAccess());
    }

    #[Test]
    public function die_unterlage_erscheint_als_druckseite_mit_programmstand(): void
    {
        $this->anmelden(Rolle::Administrator);
        $seite = $this->get(Pruefunterlagenseite::getUrl(['art' => 'toms']))->assertOk()
            ->assertSee('Technische und organisatorische Maßnahmen (Art. 32 DSGVO)')->assertSee('Fassung für den Programmstand')
            ->assertSee('<table>', false);

        // Verweise zwischen den Unterlagen bleiben Links in Fundus, Verweise ins Repository werden Text
        $html = app(Pruefunterlagen::class)->html('verfahrensdoku', fn (string $art): string => '/unterlage/'.$art);
        $this->assertStringContainsString('href="/unterlage/toms"', $html);
        $this->assertStringNotContainsString('href="../technik/', $html);
        $this->assertStringContainsString('title="docs/technik/installation.md"', $html);
        unset($seite);
    }

    #[Test]
    public function der_vereins_export_enthaelt_die_unterlagen(): void
    {
        $ordner = sys_get_temp_dir().'/export-unterlagen-'.uniqid();
        $protokoll = app(Vereinsexport::class)->erstellen($ordner, '2026-11-27', ['Verwaltung']);
        $dateien = array_column($protokoll, 'datei');
        foreach (['verfahrensdoku', 'vvt', 'toms'] as $art) {
            $this->assertContains("dokumentation/{$art}.md", $dateien);
        }
        $this->assertSame(file_get_contents(base_path('docs/vvt/toms.md')), file_get_contents($ordner.'/dokumentation/toms.md'));
        exec('rm -rf '.escapeshellarg($ordner));
    }
}

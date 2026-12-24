<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Support\Version;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Stand des Codes (Commit, Release) unten in der Seitenleiste */
final class VersionTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function tearDown(): void
    {
        Version::vergessen();
        parent::tearDown();
    }

    private function stand(?string $commit, ?string $release): void
    {
        config(['app.commit' => $commit, 'app.release' => $release]);
        Version::vergessen();
    }

    #[Test]
    public function im_image_kommen_commit_und_release_aus_dem_bau(): void
    {
        $this->stand('0123456789abcdef0123456789abcdef01234567', 'v1.2.0');

        $this->assertSame('0123456', Version::commitKurz());
        $this->assertSame('v1.2.0', Version::release());
    }

    #[Test]
    public function ohne_bauwerte_liest_fundus_den_stand_aus_git(): void
    {
        $this->stand(null, null);
        if (! is_dir(base_path('.git'))) {
            $this->markTestSkipped('Kein Git-Verzeichnis (z. B. im Docker-Image).');
        }

        $this->assertMatchesRegularExpression('/^[0-9a-f]{40}$/', (string) Version::commit());
    }

    #[Test]
    public function ein_unsinniger_commit_wird_nicht_angezeigt(): void
    {
        $this->stand('<script>', null);

        $this->assertNull(Version::commit());
    }

    #[Test]
    public function die_seitenleiste_zeigt_den_stand(): void
    {
        $this->stand('0123456789abcdef0123456789abcdef01234567', 'v1.2.0');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Vorstand);

        $this->actingAs($user)->get('/verwaltung')->assertOk()
            ->assertSee('v1.2.0')
            ->assertSee('title="Commit 0123456789abcdef0123456789abcdef01234567 auf GitHub öffnen"', false)
            ->assertSee('href="https://github.com/fundus-verein/fundus/tree/0123456789abcdef0123456789abcdef01234567" target="_blank" rel="noopener noreferrer"', false);
    }
}

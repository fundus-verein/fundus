<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use Livewire\Attributes\Locked;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Was mount() mit abort_if()/abort_unless() prüft, darf der Browser danach nicht mehr ändern: Öffentliche Eigenschaften
 * einer Livewire-Seite lassen sich sonst mit jeder Anfrage neu setzen, und mount() läuft nur beim Öffnen (Audit 22.12.2026,
 * S-01 bis S-03, N-04). Darum tragen sie #[Locked].
 */
final class GeschuetzteEigenschaftenTest extends TestCase
{
    #[Test]
    public function in_mount_gepruefte_eigenschaften_sind_gesperrt(): void
    {
        $offen = [];
        $geprueft = 0;
        foreach (Finder::create()->files()->in(__DIR__.'/../../app/Filament')->name('*.php') as $datei) {
            $quelltext = $datei->getContents();
            if (preg_match('/function mount\(.*?\n    \}/s', $quelltext, $mount) !== 1
                || preg_match_all('/abort_(?:if|unless)\((.*?)\);/s', $mount[0], $abbrueche) === 0) {
                continue;
            }
            preg_match_all('/\$this->(\w+)\b(?!\()/', implode("\n", $abbrueche[1]), $namen);
            foreach (array_unique($namen[1]) as $name) {
                // Eigenschaft samt Attributen direkt darüber
                if (preg_match('/((?:    #\[[^\n]+\n)*)    public [?\w|]+ \$'.$name.'\b/', $quelltext, $treffer) !== 1) {
                    continue;
                }
                $geprueft++;
                if (! str_contains($treffer[1], '#[Locked]')) {
                    $offen[] = $datei->getRelativePathname().': $'.$name;
                }
            }
        }
        $this->assertSame([], $offen, 'Bitte #[Locked] ergänzen (Livewire\Attributes\Locked)');
        $this->assertGreaterThan(5, $geprueft);
    }

    #[Test]
    public function volle_iban_zeigt_nur_der_protokollierte_knopf(): void
    {
        $this->assertNotSame([], (new \ReflectionProperty(PartnerAnsicht::class, 'ibanVoll'))->getAttributes(Locked::class));
    }
}

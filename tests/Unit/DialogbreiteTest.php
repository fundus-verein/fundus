<?php

declare(strict_types=1);

namespace Tests\Unit;

use FilesystemIterator;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;

/**
 * Drei Dialogbreiten statt zehn (Vereinheitlichen V15 B3, 6.12.2026): Jeder Dialog nimmt
 * `Dialogbreite::SCHMAL`, `NORMAL` oder `BREIT`. Eine neue Breite kommt in `App\Filament\Dialogbreite`,
 * nicht als `Width::…` an einen einzelnen Dialog.
 */
final class DialogbreiteTest extends TestCase
{
    #[Test]
    public function dialoge_nehmen_nur_die_drei_breiten(): void
    {
        $basis = dirname(__DIR__, 2);
        $funde = [];
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($basis.'/app', FilesystemIterator::SKIP_DOTS));
        foreach ($dateien as $datei) {
            /** @var SplFileInfo $datei */
            if ($datei->getExtension() !== 'php') {
                continue;
            }
            $zeilen = file($datei->getPathname()) ?: [];
            foreach ($zeilen as $nr => $zeile) {
                if (str_contains($zeile, 'modalWidth(') && ! str_contains($zeile, 'Dialogbreite::')) {
                    $funde[] = substr($datei->getPathname(), strlen($basis) + 1).':'.($nr + 1).': '.trim($zeile);
                }
            }
        }

        $this->assertSame([], $funde, "Dialogbreite nur über App\\Filament\\Dialogbreite:\n".implode("\n", $funde));
    }
}

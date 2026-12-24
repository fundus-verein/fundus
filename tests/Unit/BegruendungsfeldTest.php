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
 * Begründung, Grund und Kommentar kommen aus einem Baustein (Vereinheitlichen V15 B4, 6.12.2026):
 * `App\Filament\Begruendungsfeld` (korrektur, grund, kommentar) oder, an einer Zeitreihe,
 * `Gueltigkeitsfelder::anlass()`, das bei weit rückwirkenden Änderungen selbst zur Pflicht wird.
 * Eigene Beschriftung, bedingte Pflicht und Hinweis gehen über die Parameter und Aufrufe danach.
 * Ebenso kommt das Datumsfeld „ab“ einer Zeitreihe aus `Gueltigkeitsfelder::ab()`.
 */
final class BegruendungsfeldTest extends TestCase
{
    private const array BAUSTEINE = [
        'app/Filament/Begruendungsfeld.php',
        'app/Filament/Gueltigkeitsfelder.php',
    ];

    #[Test]
    public function begruendungsfelder_kommen_aus_dem_baustein(): void
    {
        $basis = dirname(__DIR__, 2);
        $funde = [];
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($basis.'/app', FilesystemIterator::SKIP_DOTS));
        foreach ($dateien as $datei) {
            /** @var SplFileInfo $datei */
            $pfad = substr($datei->getPathname(), strlen($basis) + 1);
            if ($datei->getExtension() !== 'php' || in_array($pfad, self::BAUSTEINE, true)) {
                continue;
            }
            $zeilen = file($datei->getPathname()) ?: [];
            foreach ($zeilen as $nr => $zeile) {
                if (preg_match("/Textarea::make\\('(begruendung|grund|kommentar)'|DatePicker::make\\('ab'\\)/", $zeile) === 1) {
                    $funde[] = $pfad.':'.($nr + 1).': '.trim($zeile);
                }
            }
        }

        $this->assertSame([], $funde, "Begründungs- und Ab-Felder über Begruendungsfeld bzw. Gueltigkeitsfelder bauen:\n".implode("\n", $funde));
    }
}

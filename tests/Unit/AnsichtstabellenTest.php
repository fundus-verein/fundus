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
 * Tabellen in Ansichten (Blade) nehmen die Klasse fu-tabelle aus filament/teile/kompakt.blade.php
 * (Vereinheitlichen V15 B1, 6.12.2026). Vorher setzte jede Ansicht ihre Zellen mit eigenen
 * $kopf/$zelle-Stilen, in fünf Varianten. Druckansichten behalten ihr Raster fürs Papier.
 */
final class AnsichtstabellenTest extends TestCase
{
    /** @var array<string, string> Datei => Grund */
    private const array AUSNAHMEN = [
        'resources/views/filament/seiten/bestandsliste.blade.php' => 'Druckansicht',
        'resources/views/filament/seiten/inventarverzeichnis.blade.php' => 'Druckansicht',
        'resources/views/filament/seiten/veranstaltungsdruck.blade.php' => 'Druckansicht',
        'resources/views/filament/seiten/kalender.blade.php' => 'Monatsraster, keine Liste',
        'resources/views/filament/seiten/platzhalter-legende.blade.php' => 'Klickliste neben dem Editor, keine Datentabelle',
        'resources/views/filament/seiten/start.blade.php' => 'Arbeitslisten der Startseite (eigene Klasse fundus-arbeitslisten)',
    ];

    #[Test]
    public function ansichtstabellen_nehmen_fu_tabelle(): void
    {
        $basis = dirname(__DIR__, 2);
        $funde = [];
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($basis.'/resources/views/filament', FilesystemIterator::SKIP_DOTS));
        foreach ($dateien as $datei) {
            /** @var SplFileInfo $datei */
            $pfad = substr($datei->getPathname(), strlen($basis) + 1);
            if (isset(self::AUSNAHMEN[$pfad])) {
                continue;
            }
            $text = (string) file_get_contents($datei->getPathname());
            if (preg_match('/<table (style="width: 100%|class="w-full)|\$(kopf|zelle) = /', $text) === 1) {
                $funde[] = $pfad;
            }
        }

        $this->assertSame([], $funde, "Tabellen in Ansichten mit class=\"fu-tabelle\" bauen:\n".implode("\n", $funde));
    }
}

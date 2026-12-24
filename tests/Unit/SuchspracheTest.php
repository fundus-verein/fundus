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
 * Jede Suche spricht die Suchsprache (V14, 6.12.2026): App\Support\Suche\Suchmuster statt eigenem `ilike`.
 * Sonst findet ein Feld „Müller“ für „Mueller“ und das nächste nicht. Ausnahmen nur mit Grund.
 */
final class SuchspracheTest extends TestCase
{
    /** @var array<string, string> Datei unter app/ => Grund */
    private const array AUSNAHMEN = [
        'Antraege/Auszahlungen.php' => 'Abgleich Verwendungszweck ↔ Antragsnummer, keine Eingabe',
        'Support/Suche/Suchmuster.php' => 'der Baustein selbst (nur im Kommentar)',
    ];

    #[Test]
    public function kein_eigenes_ilike(): void
    {
        $wurzel = dirname(__DIR__, 2).'/app';
        $treffer = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($wurzel, FilesystemIterator::SKIP_DOTS));
        /** @var SplFileInfo $datei */
        foreach ($iterator as $datei) {
            if (! $datei->isFile() || ! str_ends_with($datei->getFilename(), '.php')) {
                continue;
            }
            $pfad = substr($datei->getPathname(), strlen($wurzel) + 1);
            if (! isset(self::AUSNAHMEN[$pfad]) && preg_match('/\bilike\b/i', (string) file_get_contents($datei->getPathname())) === 1) {
                $treffer[] = $pfad;
            }
        }

        $this->assertSame([], $treffer, 'Eigene ilike-Suche: bitte App\Support\Suche\Suchmuster nehmen (sql(), werteSql(), anwenden(), passt()).');
    }
}

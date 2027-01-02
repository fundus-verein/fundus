<?php

declare(strict_types=1);

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Finder\Finder;

/**
 * Das Produktions-Abbild installiert ohne Entwicklungspakete (Dockerfile: composer install --no-dev). Was die Anwendung benutzt,
 * muss darum in „require“ stehen, nicht nur in „require-dev“; lokal und in der CI fällt ein Fehler sonst nicht auf.
 */
final class AbhaengigkeitenTest extends TestCase
{
    #[Test]
    public function die_anwendung_benutzt_keine_entwicklungspakete(): void
    {
        $wurzel = dirname(__DIR__, 2);
        /** @var array{packages: list<array{name: string, autoload?: array{psr-4?: array<string, mixed>}}>, packages-dev: list<array{name: string, autoload?: array{psr-4?: array<string, mixed>}}>} $sperre */
        $sperre = json_decode((string) file_get_contents($wurzel.'/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
        $raeume = fn (array $pakete): array => array_merge(...array_map(fn (array $p): array => array_fill_keys(array_keys($p['autoload']['psr-4'] ?? []), $p['name']), $pakete));
        $nurEntwicklung = array_diff_key($raeume($sperre['packages-dev']), $raeume($sperre['packages']), ['App\\' => 1, '' => 1]);
        $this->assertNotSame([], $nurEntwicklung);

        $funde = [];
        foreach (Finder::create()->files()->name('*.php')->in([$wurzel.'/app', $wurzel.'/config', $wurzel.'/routes', $wurzel.'/bootstrap/'])->exclude('cache') as $datei) {
            preg_match_all('/^use ([A-Za-z0-9_\\\\]+)/m', $datei->getContents(), $t);
            foreach ($t[1] as $klasse) {
                foreach ($nurEntwicklung as $raum => $paket) {
                    if (is_string($raum) && str_starts_with($klasse, $raum) && ! str_starts_with($klasse, 'Database\\')) {
                        $funde[] = $datei->getRelativePathname().': '.$klasse.' ('.$paket.')';
                    }
                }
            }
        }
        $this->assertSame([], $funde);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Dokumente;

use App\Dokumente\Stapel\Prozesspool;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/** Parallele Programmaufrufe für pdftoppm und Tesseract (26.11.2026: 23 Seiten brauchten 4½ Minuten) */
final class ProzesspoolTest extends TestCase
{
    #[Test]
    public function die_befehle_laufen_gleichzeitig_und_behalten_ihren_schluessel(): void
    {
        $befehle = [];
        foreach ([3, 7, 12] as $seite) {
            $befehle[$seite] = [PHP_BINARY, '-r', "usleep(300000); echo {$seite} * 2;"];
        }
        $ergebnis = [];
        $beginn = microtime(true);

        Prozesspool::ausfuehren($befehle, 3, 10, function (array $befehl, Process $prozess, int $seite) use (&$ergebnis): void {
            $ergebnis[$seite] = $prozess->getOutput();
        });

        ksort($ergebnis);
        $this->assertSame([3 => '6', 7 => '14', 12 => '24'], $ergebnis);
        $this->assertLessThan(0.85, microtime(true) - $beginn, 'nacheinander wären es mindestens 0,9 s');
    }

    #[Test]
    public function nie_mehr_als_erlaubt_auf_einmal(): void
    {
        $ordner = sys_get_temp_dir().'/pool'.uniqid();
        mkdir($ordner);
        // Jeder Prozess legt beim Start eine Datei an, zählt die laufenden und löscht seine Datei am Ende
        $skript = 'touch($argv[1]); usleep(150000); echo count(glob(dirname($argv[1])."/*")); unlink($argv[1]);';
        $befehle = array_map(fn (int $i): array => [PHP_BINARY, '-r', $skript, $ordner.'/'.$i], range(1, 6));
        $hoechstens = 0;

        Prozesspool::ausfuehren($befehle, 2, 10, function (array $befehl, Process $prozess) use (&$hoechstens): void {
            $hoechstens = max($hoechstens, (int) $prozess->getOutput());
        });
        rmdir($ordner);

        $this->assertLessThanOrEqual(2, $hoechstens);
    }

    #[Test]
    public function ein_haengender_prozess_bricht_nach_dem_zeitlimit_ab(): void
    {
        $this->expectException(ProcessTimedOutException::class);
        Prozesspool::ausfuehren([[PHP_BINARY, '-r', 'sleep(5);']], 1, 1, fn () => null);
    }
}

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
 * Jede Liste hat Trichter und Suchsprache (Vereinheitlichen V15 B6, 6.12.2026): Eine Seite mit Tabelle
 * erbt von App\Filament\Listenseite oder ruft mitSpaltenfiltern() selbst auf. Zuletzt fehlte das bei
 * „Automatische Nachrichten“.
 *
 * Datum und Geld zeigen die Listen über Spalte::datum und Spalte::geld (B5): gleiche Schreibweise, leer „–“,
 * Betrag rechtsbündig, Trichter nach Art (Datum: Jahre, Geld: Bereich).
 */
final class ListenEinheitlichTest extends TestCase
{
    #[Test]
    public function jede_tabelle_hat_spaltenfilter(): void
    {
        $basis = dirname(__DIR__, 2);
        $ohne = [];
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($basis.'/app/Filament/Seiten', FilesystemIterator::SKIP_DOTS));
        foreach ($dateien as $datei) {
            /** @var SplFileInfo $datei */
            $text = (string) file_get_contents($datei->getPathname());
            if (str_contains($text, 'function table(Table') && ! str_contains($text, 'mitSpaltenfiltern(') && ! str_contains($text, 'extends Listenseite')) {
                $ohne[] = substr($datei->getPathname(), strlen($basis) + 1);
            }
        }

        $this->assertSame([], $ohne, "Tabellen ohne Spaltenfilter (Listenseite erben oder mitSpaltenfiltern aufrufen):\n".implode("\n", $ohne));
    }

    #[Test]
    public function datum_und_geld_ueber_spalte(): void
    {
        $basis = dirname(__DIR__, 2);
        $funde = [];
        $dateien = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($basis.'/app/Filament', FilesystemIterator::SKIP_DOTS));
        foreach ($dateien as $datei) {
            /** @var SplFileInfo $datei */
            $zeilen = file($datei->getPathname()) ?: [];
            foreach ($zeilen as $nr => $zeile) {
                if (preg_match('/TextColumn::make\(\'[a-z_]+\'\).*Anzeige::(euro|datum)\(\$state\)/', $zeile) === 1) {
                    $funde[] = substr($datei->getPathname(), strlen($basis) + 1).':'.($nr + 1);
                }
            }
        }

        $this->assertSame([], $funde, "Datum und Geld über Spalte::datum bzw. Spalte::geld:\n".implode("\n", $funde));
    }
}

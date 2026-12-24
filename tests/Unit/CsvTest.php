<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CsvTest extends TestCase
{
    #[Test]
    #[DataProvider('felder')]
    public function formeln_werden_text_und_zahlen_bleiben(string $wert, string $erwartet): void
    {
        $this->assertSame($erwartet, Csv::feld($wert));
    }

    /** @return array<string, array{string, string}> */
    public static function felder(): array
    {
        return [
            'Formel' => ['=HYPERLINK("http://example.org")', '\'=HYPERLINK("http://example.org")'],
            'Plus mit Funktion' => ['+SUM(A1)', "'+SUM(A1)"],
            'Minus mit Befehl' => ["-1+cmd|' /C calc'!A0", "'-1+cmd|' /C calc'!A0"],
            'At' => ['@SUM(A1)', "'@SUM(A1)"],
            'Tabulator' => ["\t=1", "'\t=1"],
            'Zahl mit Zeilenumbruch und Formel' => ["-1\n=A1", "'-1\n=A1"],
            'negativer Betrag' => ['-12.00', '-12.00'],
            'negativer Betrag deutsch' => ['-1.234,50', '-1.234,50'],
            'Telefonnummer' => ['+49 621 (0) 123-45', '+49 621 (0) 123-45'],
            'Datum' => ['2026-12-22', '2026-12-22'],
            'Zeitraum' => ['[2026-01-01,)', '[2026-01-01,)'],
            'Name' => ['Müller-Lüdenscheidt', 'Müller-Lüdenscheidt'],
            'leer' => ['', ''],
        ];
    }
}

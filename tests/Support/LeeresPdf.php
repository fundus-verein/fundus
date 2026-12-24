<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Eine PDF-Datei mit leeren Seiten in beliebiger Größe, von Hand geschrieben (ein paar hundert Byte). So lässt sich
 * eine übergroße Seite (Plakat, Bauplan) prüfen, ohne eine große Datei ins Repository zu legen.
 */
final class LeeresPdf
{
    /**
     * @param  list<array{0: int, 1: int}>  $seiten  je Seite [Breite, Höhe] in PDF-Punkten (1/72 Zoll; A4 = 595 × 842)
     */
    public static function schreiben(array $seiten, string $ziel): void
    {
        $kinder = implode(' ', array_map(fn (int $i): string => (3 + $i).' 0 R', array_keys($seiten)));
        $objekte = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids ['.$kinder.'] /Count '.count($seiten).' >>',
        ];
        foreach ($seiten as [$breite, $hoehe]) {
            $objekte[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 {$breite} {$hoehe}] >>";
        }

        $pdf = "%PDF-1.4\n";
        $stellen = [];
        foreach ($objekte as $i => $objekt) {
            $stellen[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$objekt}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objekte) + 1)."\n0000000000 65535 f \n";
        foreach ($stellen as $stelle) {
            $pdf .= sprintf("%010d 00000 n \n", $stelle);
        }
        $pdf .= 'trailer << /Size '.(count($objekte) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        file_put_contents($ziel, $pdf);
    }
}

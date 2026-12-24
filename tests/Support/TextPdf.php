<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Eine PDF-Datei mit Textebene, von Hand geschrieben: je Zeile ein Textstück in Helvetica, eine leere Zeile trennt
 * Absätze. Reicht für pdftotext (Gegenüberstellung von Regelwerken), ohne eine Datei ins Repository zu legen.
 */
final class TextPdf
{
    /** @param  list<string>  $zeilen */
    public static function inhalt(array $zeilen): string
    {
        $strom = "BT /F1 11 Tf 14 TL 56 800 Td\n";
        foreach ($zeilen as $zeile) {
            $text = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], (string) mb_convert_encoding($zeile, 'Windows-1252', 'UTF-8'));
            $strom .= "({$text}) Tj T*\n";
        }
        $strom .= 'ET';
        $objekte = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            '<< /Length '.strlen($strom)." >>\nstream\n{$strom}\nendstream",
        ];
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

        return $pdf.'trailer << /Size '.(count($objekte) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}

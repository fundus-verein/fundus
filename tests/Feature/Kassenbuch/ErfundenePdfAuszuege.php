<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

/**
 * Erfundene Kontoauszüge als PDF mit Textebene, aufgebaut wie die einer Sparkasse: Konto und IBAN im Kopf, je ein
 * Kontostand am Anfang (Schluss des vorigen Auszugs) und am Ende. Das PDF schreiben wir selbst, damit der Test die
 * echte Kette mit pdftotext prüft und keine fremde Datei im Repository liegt.
 */
trait ErfundenePdfAuszuege
{
    /** @return list<string> */
    private static function auszugszeilen(string $nummer = '3', string $jahr = '2026', string $alt = '26.02.2026', string $anfang = '100,00',
        string $neu = '31.03.2026', string $ende = '1.105,32', string $iban = 'DE02 1203 0000 0000 2020 51'): array
    {
        return [
            'Testbank Beispielstadt',
            "Kontoauszug {$nummer}/{$jahr}                              Seite 1 von 2",
            "Girokonto 202051, {$iban}",
            'Beispielverein e. V.',
            'Datum        Erläuterung                                 Betrag Soll EUR   Betrag Haben EUR',
            "Kontostand am {$alt}, Auszug Nr. 2                                   {$anfang}",
            '05.03.2026   Gutschrift Erika Beispiel DE02 5001 0517 0137 0750 30            1.010,22',
            '31.03.2026   Entgelt                                     -4,90',
            "Kontostand am {$neu} um 20:05 Uhr                                    {$ende}",
            'Der Kontostand kann Beträge mit späterer Wertstellung enthalten, bitte Hinweise zum Kontoauszug beachten.',
        ];
    }

    /** @param  list<string>  $zeilen */
    private static function pdfMitText(array $zeilen): string
    {
        $inhalt = "BT /F1 9 Tf 12 TL 40 800 Td\n";
        foreach ($zeilen as $zeile) {
            $latein = (string) mb_convert_encoding($zeile, 'Windows-1252', 'UTF-8');
            $inhalt .= '('.addcslashes($latein, '()\\').") Tj T*\n";
        }
        $inhalt .= 'ET';
        $objekte = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Courier /Encoding /WinAnsiEncoding >>',
            '<< /Length '.strlen($inhalt)." >>\nstream\n{$inhalt}\nendstream",
        ];
        $pdf = "%PDF-1.4\n";
        $stellen = [];
        foreach ($objekte as $i => $objekt) {
            $stellen[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$objekt}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objekte) + 1)."\n0000000000 65535 f \n"
            .implode('', array_map(fn (int $s): string => sprintf("%010d 00000 n \n", $s), $stellen));

        return $pdf.'trailer << /Size '.(count($objekte) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }

    private static function pdfDatei(string $inhalt): string
    {
        $pfad = tempnam(sys_get_temp_dir(), 'test').'.pdf';
        file_put_contents($pfad, $inhalt);

        return $pfad;
    }
}

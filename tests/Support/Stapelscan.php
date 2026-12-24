<?php

declare(strict_types=1);

namespace Tests\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;

/**
 * Baut für Tests eine PDF, die wie ein Scan-Stapel aussieht: jede Seite ein Bild (JPEG) in A4,
 * oben rechts optional ein QR-Code, dazu ein paar „Textzeilen“ als schwarze Balken.
 *
 * Eine echte Scanner-PDF ist ebenfalls eine Folge ganzseitiger Bilder, darum prüft das dieselben
 * Schritte wie in der Praxis (Seiten als Bild ausgeben, Code lesen, Seiten auszugsweise kopieren).
 * Alle Inhalte sind erfunden (AGENTS.md: keine echten Vereinsdaten).
 */
final class Stapelscan
{
    /** A4 bei 150 dpi */
    private const int BREITE = 1240;

    private const int HOEHE = 1754;

    /** @var array<string, string> Seitenbeschreibung → fertige PDF; dieselben Seiten ergeben dieselbe Datei */
    private static array $fertig = [];

    /**
     * @param  list<array{qr?: string, leer?: bool, zeilen?: int, titel?: string}>  $seiten
     */
    public static function schreiben(array $seiten, string $ziel): void
    {
        // Jede Seite zu zeichnen kostet Zeit; viele Tests bauen denselben Stapel, also einmal je Testprozess
        $schluessel = serialize($seiten);
        if (! isset(self::$fertig[$schluessel])) {
            $bilder = [];
            foreach ($seiten as $seite) {
                $bilder[] = self::seite($seite['qr'] ?? null, $seite['leer'] ?? false, $seite['zeilen'] ?? 12, $seite['titel'] ?? null);
            }
            self::$fertig[$schluessel] = self::pdf($bilder);
        }
        file_put_contents($ziel, self::$fertig[$schluessel]);
    }

    private static function seite(?string $qr, bool $leer, int $zeilen, ?string $titel = null): string
    {
        $bild = imagecreatetruecolor(self::BREITE, self::HOEHE);
        $weiss = (int) imagecolorallocate($bild, 255, 255, 255);
        $schwarz = (int) imagecolorallocate($bild, 0, 0, 0);
        imagefilledrectangle($bild, 0, 0, self::BREITE, self::HOEHE, $weiss);

        if (! $leer) {
            for ($i = 0; $i < $zeilen; $i++) {
                imagefilledrectangle($bild, 150, 500 + $i * 60, 150 + 700 + ($i % 3) * 80, 515 + $i * 60, $schwarz);
            }
        }
        if ($titel !== null) {
            self::titel($bild, $titel, $schwarz);
        }
        if ($qr !== null) {
            self::qr($bild, $qr, $schwarz, $weiss);
        }

        ob_start();
        imagejpeg($bild, null, 92);

        return (string) ob_get_clean();
    }

    /**
     * Titelzeile in echter Schrift (DejaVu Sans, 40 px ≈ 19 pt bei 150 dpi), damit die Texterkennung
     * etwas Lesbares findet. Die Seitenbilder sind 150 dpi; Fundus rendert für die Texterkennung neu.
     */
    private static function titel(\GdImage $bild, string $text, int $schwarz): void
    {
        $schrift = '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf';
        if (! is_file($schrift)) {
            throw new \RuntimeException('Für den Test fehlt die Schrift DejaVu Sans (fonts-dejavu-core).');
        }
        imagettftext($bild, 40, 0, 150, 330, $schwarz, $schrift, $text);
    }

    /** QR-Code oben rechts, Modul 6 Pixel (= 1 mm bei 150 dpi), Ruhezone 4 Module */
    private static function qr(\GdImage $bild, string $text, int $schwarz, int $weiss): void
    {
        $matrix = Encoder::encode($text, ErrorCorrectionLevel::M(), 'UTF-8', null, false)->getMatrix();
        $modul = 6;
        $ruhe = 4;
        $kante = ($matrix->getWidth() + 2 * $ruhe) * $modul;
        $x0 = self::BREITE - $kante - 80;
        $y0 = 80;
        imagefilledrectangle($bild, $x0, $y0, $x0 + $kante, $y0 + $kante, $weiss);
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $px = $x0 + ($x + $ruhe) * $modul;
                    $py = $y0 + ($y + $ruhe) * $modul;
                    imagefilledrectangle($bild, $px, $py, $px + $modul - 1, $py + $modul - 1, $schwarz);
                }
            }
        }
    }

    /** @param  list<string>  $jpegs */
    private static function pdf(array $jpegs): string
    {
        $anzahl = count($jpegs);
        $objekte = [];
        $objekte[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $kinder = [];
        for ($i = 0; $i < $anzahl; $i++) {
            $kinder[] = (3 + 3 * $i).' 0 R';
        }
        $objekte[2] = '<< /Type /Pages /Kids ['.implode(' ', $kinder).'] /Count '.$anzahl.' >>';
        foreach ($jpegs as $i => $jpeg) {
            $seite = 3 + 3 * $i;
            $inhalt = $seite + 1;
            $bild = $seite + 2;
            $objekte[$seite] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /XObject << /Bild {$bild} 0 R >> >> /Contents {$inhalt} 0 R >>";
            $strom = 'q 595.28 0 0 841.89 0 0 cm /Bild Do Q';
            $objekte[$inhalt] = '<< /Length '.strlen($strom)." >>\nstream\n{$strom}\nendstream";
            $objekte[$bild] = '<< /Type /XObject /Subtype /Image /Width '.self::BREITE.' /Height '.self::HOEHE
                .' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($jpeg)." >>\nstream\n{$jpeg}\nendstream";
        }

        $pdf = "%PDF-1.4\n";
        $versatz = [];
        foreach ($objekte as $nummer => $inhalt) {
            $versatz[$nummer] = strlen($pdf);
            $pdf .= "{$nummer} 0 obj\n{$inhalt}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref'."\n0 ".(count($objekte) + 1)."\n0000000000 65535 f \n";
        foreach ($versatz as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }
        $pdf .= 'trailer << /Size '.(count($objekte) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";

        return $pdf;
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit\Dokumente;

use App\Dokumente\Stapel\PhpQrLeser;
use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Große Fotos (Handyfoto einer Quittung) liest der QR-Leser verkleinert, damit der Hintergrunddienst
 * nicht an seinen 256 MB scheitert (23.11.2026, Speicherüberlauf in GDLuminanceSource).
 */
final class PhpQrLeserTest extends TestCase
{
    #[Test]
    public function verkleinert_nur_bilder_ueber_der_grenze(): void
    {
        $a4 = imagecreatetruecolor(1240, 1754);
        $this->assertSame($a4, PhpQrLeser::verkleinern($a4), 'PDF-Seite mit 150 dpi bleibt, wie sie ist');

        $foto = PhpQrLeser::verkleinern(imagecreatetruecolor(4000, 3000));
        $this->assertSame([1800, 1350], [imagesx($foto), imagesy($foto)]);

        $hoch = PhpQrLeser::verkleinern(imagecreatetruecolor(3000, 4000));
        $this->assertSame([1350, 1800], [imagesx($hoch), imagesy($hoch)]);
    }

    /**
     * Eigener Prozess: Die 256 MB gelten für den ganzen Prozess. In der CI liefen davor viele andere Tests im selben,
     * deren Speicher zählte mit, und der Test brach je nach Verteilung ab. Im Hintergrunddienst gibt es diesen Ballast nicht.
     */
    #[Test]
    #[RunInSeparateProcess]
    #[Group('langsam')]
    public function liest_den_code_aus_einem_grossen_foto_mit_wenig_speicher(): void
    {
        $bild = imagecreatetruecolor(4000, 3000);
        $weiss = (int) imagecolorallocate($bild, 255, 255, 255);
        $schwarz = (int) imagecolorallocate($bild, 0, 0, 0);
        imagefilledrectangle($bild, 0, 0, 3999, 2999, $weiss);
        // Erfundener Inhalt, Modul 16 Pixel, unten links: Der Leser muss die ganze Seite absuchen, nicht nur die Ecke oben rechts
        $matrix = Encoder::encode('FV1|TRENNER', ErrorCorrectionLevel::M(), 'UTF-8', null, false)->getMatrix();
        for ($y = 0; $y < $matrix->getHeight(); $y++) {
            for ($x = 0; $x < $matrix->getWidth(); $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $px = 300 + ($x + 4) * 16;
                    $py = 2300 + ($y + 4) * 16;
                    imagefilledrectangle($bild, $px, $py, $px + 15, $py + 15, $schwarz);
                }
            }
        }
        $datei = tempnam(sys_get_temp_dir(), 'qr').'.png';
        imagepng($bild, $datei);
        unset($bild);

        $vorher = ini_set('memory_limit', '256M');
        try {
            $this->assertSame('FV1|TRENNER', (new PhpQrLeser)->lesen($datei));
        } finally {
            ini_set('memory_limit', (string) $vorher);
            @unlink($datei);
        }
    }
}

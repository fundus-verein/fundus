<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

use Zxing\QrReader;

/**
 * QR-Codes mit einer reinen PHP-Bibliothek lesen (khanamiryan/qrcode-detector-decoder, Apache-2.0,
 * Portierung von ZXing). Sie braucht nur GD, kein zusätzliches Programm im Image.
 *
 * Eigene Formulare tragen den Code oben rechts (technische Konzeption 3.2). Darum sucht der Leser
 * zuerst nur dort: Das ist viel schneller als die ganze Seite und findet keine fremden Codes aus
 * dem Fließtext. Nur wenn dort nichts steht, sucht er auf der ganzen Seite (ein Formular, das
 * beim Scannen verdreht oder verschoben wurde).
 *
 * Große Bilder (Handyfoto einer Quittung, 12 Megapixel und mehr) verkleinert er vorher auf höchstens
 * MAX_KANTE Pixel an der längeren Seite: Die Bibliothek legt je Pixel mehrere PHP-Werte an und
 * sprengte damit die 256 MB des Hintergrunddienstes (23.11.2026, Speicherüberlauf in
 * GDLuminanceSource). Eine PDF-Seite mit 150 dpi (A4: 1240 × 1754) bleibt unverändert; ein QR-Code
 * ist auch nach dem Verkleinern noch weit über 100 Pixel groß.
 */
final class PhpQrLeser implements QrLeser
{
    /** Ausschnitt oben rechts: rechte Hälfte, obere Drittel der Seite */
    private const float ECKE_BREITE = 0.5;

    private const float ECKE_HOEHE = 0.33;

    public const int MAX_KANTE = 1800;

    public function lesen(string $bild): ?string
    {
        $seite = @imagecreatefrompng($bild);
        if ($seite === false) {
            return null;
        }
        $seite = self::verkleinern($seite);

        try {
            $breite = imagesx($seite);
            $hoehe = imagesy($seite);
            // Ein winziges Bild (z. B. ein eingegangenes Symbolbild) hat keine Ecke zum Ausschneiden
            $ecke = $breite * self::ECKE_BREITE >= 1 && $hoehe * self::ECKE_HOEHE >= 1 ? imagecrop($seite, [
                'x' => (int) ($breite * (1 - self::ECKE_BREITE)),
                'y' => 0,
                'width' => (int) ($breite * self::ECKE_BREITE),
                'height' => (int) ($hoehe * self::ECKE_HOEHE),
            ]) : false;
            if ($ecke !== false) {
                $text = $this->dekodieren($ecke);
                if ($text !== null) {
                    return $text;
                }
            }

            return $this->dekodieren($seite);
        } finally {
            unset($seite);
        }
    }

    /** Auf höchstens MAX_KANTE Pixel an der längeren Seite verkleinern (Seitenverhältnis bleibt) */
    public static function verkleinern(\GdImage $bild): \GdImage
    {
        return Seitengroesse::verkleinern($bild, self::MAX_KANTE);
    }

    private function dekodieren(\GdImage $bild): ?string
    {
        try {
            $text = new QrReader($bild, QrReader::SOURCE_TYPE_RESOURCE, false)->text();
        } catch (\Throwable) {
            // Die Bibliothek wirft bei Bildern ohne Code manchmal statt „nichts gefunden“ zu melden
            return null;
        }

        return is_string($text) && $text !== '' ? $text : null;
    }
}

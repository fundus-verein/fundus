<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

/**
 * Obergrenzen für Seitenbilder, damit das Lesen eines Eingangs nie den Arbeitsspeicher sprengt (Backlog „PDF aufteilen
 * robust“, 23.11.2026: Speicherüberlauf beim Handyfoto).
 *
 * Warum hart codiert und kein Vereinsparameter? Die Grenzen hängen nicht vom Verein ab, sondern vom Speicher des
 * Hintergrunddienstes (memory_limit 256 MB in docker/frankenphp/fundus.ini). GD hält ein Bild mit 4 Byte je Bildpunkt
 * im PHP-Speicher; ein Bild mit 36 Megapixeln belegt so rund 144 MB, der Rest bleibt für Anwendung und Verkleinern.
 *
 *   - PDF-Seiten rastert pdftoppm höchstens mit MAX_KANTE Bildpunkten an der längeren Seite. Eine A4-Seite mit 300 dpi
 *     (3508 Punkte) bleibt unverändert, größere Seiten bekommen weniger dpi. Seiten über MAX_SEITE_CM (größer als A0)
 *     lehnt die Erkennung mit Meldung ab: Dort wäre die Auflösung so gering, dass weder QR-Code noch Text lesbar ist.
 *   - Bilder (Foto, Scan als JPEG/PNG/TIFF) misst getimagesize, ohne sie zu laden. Über MAX_PIXEL_BILD kommt die
 *     Meldung, darunter werden sie auf MAX_KANTE verkleinert, bevor QR-Leser und Leerseitenprüfung sie öffnen.
 */
final class Seitengroesse
{
    /** Bildpunkte an der längeren Seite eines gerasterten Seitenbilds (A4 mit 300 dpi passt hinein) */
    public const int MAX_KANTE = 3600;

    /** Längere Seite einer PDF-Seite in Zentimetern, bis zu der Fundus sie liest (DIN A0 hat 118,9 cm) */
    public const int MAX_SEITE_CM = 120;

    /** Größtes Bild, das GD im Speicher des Hintergrunddienstes öffnen darf (Bildpunkte) */
    public const int MAX_PIXEL_BILD = 36_000_000;

    private const float PUNKT_JE_ZOLL = 72.0;

    private const float CM_JE_ZOLL = 2.54;

    /**
     * Die Auflösung, mit der eine Seite gerastert wird: die gewünschte, höchstens so viel, dass die längere Seite
     * MAX_KANTE Bildpunkte nicht überschreitet.
     *
     * @param  float  $breite  in PDF-Punkten (1/72 Zoll)
     * @param  float  $hoehe  in PDF-Punkten
     */
    public static function dpi(float $breite, float $hoehe, int $dpi): int
    {
        $zoll = max($breite, $hoehe) / self::PUNKT_JE_ZOLL;
        if ($zoll <= 0) {
            return $dpi;
        }

        return max(1, min($dpi, (int) floor(self::MAX_KANTE / $zoll)));
    }

    /**
     * Seiten über MAX_SEITE_CM ablehnen, mit Seite und Maß in der Meldung.
     *
     * @param  array<int, array{0: float, 1: float}>  $masse  Seite (ab 1) => [Breite, Höhe] in PDF-Punkten
     */
    public static function seitenPruefen(array $masse): void
    {
        foreach ($masse as $seite => [$breite, $hoehe]) {
            if (max($breite, $hoehe) / self::PUNKT_JE_ZOLL * self::CM_JE_ZOLL > self::MAX_SEITE_CM) {
                throw new UebergrosseSeite(sprintf(
                    'Seite %d ist %s × %s cm groß. Fundus liest Seiten bis %d cm (etwas größer als DIN A0). Bitte die Seite verkleinert scannen; einordnen lässt sich das Dokument auch ohne Erkennung.',
                    $seite,
                    self::cm($breite),
                    self::cm($hoehe),
                    self::MAX_SEITE_CM,
                ));
            }
        }
    }

    /**
     * Ein Bild ablehnen, das zu viele Bildpunkte hat, ohne es zu laden.
     *
     * @return array{0: int, 1: int, 2: int} Breite, Höhe, Bildtyp (IMAGETYPE_*)
     */
    public static function bildPruefen(string $datei): array
    {
        $groesse = @getimagesize($datei);
        if ($groesse === false) {
            throw new \DomainException('Das Bild lässt sich nicht lesen.');
        }
        [$breite, $hoehe] = $groesse;
        if ($breite * $hoehe > self::MAX_PIXEL_BILD) {
            throw new UebergrosseSeite(sprintf(
                'Das Bild hat %s Megapixel (%d × %d). Fundus liest Bilder bis %d Megapixel. Bitte kleiner speichern oder als PDF scannen.',
                number_format($breite * $hoehe / 1_000_000, 1, ',', '.'),
                $breite,
                $hoehe,
                intdiv(self::MAX_PIXEL_BILD, 1_000_000),
            ));
        }

        return [$breite, $hoehe, $groesse[2]];
    }

    /**
     * Ein Bild (JPEG, PNG …) als PNG mit höchstens MAX_KANTE Bildpunkten an der längeren Seite. Ein PNG, das schon
     * klein genug ist, bleibt die Originaldatei.
     *
     * @return string Pfad des PNG
     */
    public static function alsPng(string $datei, string $ziel): string
    {
        [$breite, $hoehe, $typ] = self::bildPruefen($datei);
        if ($typ === IMAGETYPE_PNG && max($breite, $hoehe) <= self::MAX_KANTE) {
            return $datei;
        }
        $bild = @imagecreatefromstring((string) file_get_contents($datei));
        if ($bild === false) {
            throw new \DomainException('Das Bild lässt sich nicht lesen.');
        }
        $bild = self::verkleinern($bild);
        if (! imagepng($bild, $ziel)) {
            throw new \RuntimeException('Das Seitenbild lässt sich nicht schreiben.');
        }

        return $ziel;
    }

    /**
     * Auf höchstens $kante Bildpunkte an der längeren Seite verkleinern (Seitenverhältnis bleibt). Auch für den
     * QR-Leser und die Bilder an Mistral (dort mit eigener Kantenlänge).
     */
    public static function verkleinern(\GdImage $bild, int $kante = self::MAX_KANTE): \GdImage
    {
        $breite = imagesx($bild);
        $hoehe = imagesy($bild);
        $laengste = max($breite, $hoehe);
        if ($laengste <= $kante) {
            return $bild;
        }
        $faktor = $kante / $laengste;
        $klein = imagescale($bild, max(1, (int) round($breite * $faktor)), max(1, (int) round($hoehe * $faktor)), IMG_BICUBIC);

        return $klein !== false ? $klein : $bild;
    }

    private static function cm(float $punkte): string
    {
        return number_format($punkte / self::PUNKT_JE_ZOLL * self::CM_JE_ZOLL, 1, ',', '.');
    }
}

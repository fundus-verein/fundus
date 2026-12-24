<?php

declare(strict_types=1);

namespace Tests\Unit\Dokumente;

use App\Dokumente\Stapel\Pdfwerkzeug;
use App\Dokumente\Stapel\Seitengroesse;
use App\Dokumente\Stapel\UebergrosseSeite;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\LeeresPdf;

/**
 * Übergroße Seiten und Bilder sprengen nicht mehr den Speicher des Hintergrunddienstes: Rastern mit Pixelgrenze,
 * klare Meldung bei Seiten über DIN A0 und bei Riesenfotos (Backlog „PDF aufteilen robust“, 24.11.2026).
 */
final class SeitengroesseTest extends TestCase
{
    private string $ordner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ordner = sys_get_temp_dir().'/seitengroesse-'.bin2hex(random_bytes(4));
        mkdir($this->ordner);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->ordner.'/*') ?: [] as $datei) {
            unlink($datei);
        }
        rmdir($this->ordner);
        parent::tearDown();
    }

    #[Test]
    public function die_aufloesung_sinkt_nur_bei_grossen_seiten(): void
    {
        // A4 mit 300 dpi hat 3508 Punkte an der langen Seite: bleibt
        $this->assertSame(300, Seitengroesse::dpi(595, 842, 300));
        // A3 mit 300 dpi wären 4961 Punkte: höchstens 3600
        $this->assertSame(217, Seitengroesse::dpi(842, 1191, 300));
        // A0 quer, 150 dpi
        $this->assertSame(76, Seitengroesse::dpi(3370, 2384, 150));
    }

    #[Test]
    public function eine_seite_ueber_a0_wird_mit_mass_gemeldet(): void
    {
        Seitengroesse::seitenPruefen([1 => [595.0, 842.0], 2 => [3370.0, 2384.0]]);

        $this->expectException(UebergrosseSeite::class);
        $this->expectExceptionMessage('Seite 2 ist 141,1 × 70,6 cm groß. Fundus liest Seiten bis 120 cm');
        Seitengroesse::seitenPruefen([1 => [595.0, 842.0], 2 => [4000.0, 2000.0]]);
    }

    #[Test]
    public function pdf_seiten_werden_mit_pixelgrenze_gerastert(): void
    {
        $pdf = $this->ordner.'/stapel.pdf';
        // A4 und ein Plakat von 70 × 53 cm
        LeeresPdf::schreiben([[595, 842], [2000, 1500]], $pdf);
        $werkzeug = new Pdfwerkzeug;

        $this->assertSame([1 => [595.0, 842.0], 2 => [2000.0, 1500.0]], $werkzeug->seitenmasse($pdf));

        $bilder = $werkzeug->seitenAlsBilder($pdf, $this->ordner, 150);
        $this->assertSame([1, 2], array_keys($bilder));
        // A4 wie bisher mit 150 dpi, das Plakat mit 129 dpi statt 4167 Punkten Breite
        // Poppler rundet je nach Version auf oder ab (842 pt × 150 / 72 = 1754,2): ein Bildpunkt Spielraum
        [$breite, $hoehe] = Seitengroesse::bildPruefen($bilder[1]);
        $this->assertEqualsWithDelta(1240, $breite, 1);
        $this->assertEqualsWithDelta(1754, $hoehe, 1);
        [$breite, $hoehe] = Seitengroesse::bildPruefen($bilder[2]);
        $this->assertLessThanOrEqual(Seitengroesse::MAX_KANTE, max($breite, $hoehe));
        $this->assertGreaterThan(3000, $breite);

        file_put_contents($this->ordner.'/einzeln.png', $werkzeug->seiteAlsPng($pdf, 2, 300, $this->ordner));
        [$breite, $hoehe] = Seitengroesse::bildPruefen($this->ordner.'/einzeln.png');
        $this->assertLessThanOrEqual(Seitengroesse::MAX_KANTE, max($breite, $hoehe));

        $werkzeug->seitenPruefen($pdf);
    }

    #[Test]
    public function ein_riesiges_foto_wird_abgelehnt_ohne_es_zu_laden(): void
    {
        // Nur der Kopf einer PNG-Datei mit 8000 × 6000 Bildpunkten (48 Megapixel); getimagesize liest nur ihn
        $kopf = pack('N', 8000).pack('N', 6000)."\x08\x06\x00\x00\x00";
        $datei = $this->ordner.'/riesig.png';
        file_put_contents($datei, "\x89PNG\r\n\x1a\n".pack('N', 13).'IHDR'.$kopf.pack('N', crc32('IHDR'.$kopf)));

        $this->expectException(UebergrosseSeite::class);
        $this->expectExceptionMessage('Das Bild hat 48,0 Megapixel (8000 × 6000). Fundus liest Bilder bis 36 Megapixel.');
        Seitengroesse::alsPng($datei, $this->ordner.'/seite.png');
    }

    #[Test]
    public function ein_grosses_foto_wird_verkleinert_ein_kleines_bleibt(): void
    {
        $foto = $this->ordner.'/foto.jpg';
        imagejpeg(imagecreatetruecolor(4800, 3600), $foto);
        $png = Seitengroesse::alsPng($foto, $this->ordner.'/seite.png');
        $this->assertSame($this->ordner.'/seite.png', $png);
        $this->assertSame([3600, 2700], array_slice((array) getimagesize($png), 0, 2));

        $klein = $this->ordner.'/klein.png';
        imagepng(imagecreatetruecolor(1240, 1754), $klein);
        $this->assertSame($klein, Seitengroesse::alsPng($klein, $this->ordner.'/anders.png'));
    }
}

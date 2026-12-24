<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Support\Pdf\Vorschau;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** PDFs im Browser ansehen statt herunterladen (ZeigtPdf, PdfVorschau): nur für die Person, die sie erzeugt hat */
final class PdfVorschauTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string PDF = "%PDF-1.4\n% erfundene Vorschau\n";

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function zeigt_das_pdf_im_browser_und_erlaubt_nur_den_eigenen_rahmen(): void
    {
        $userId = $this->anmelden(Rolle::Kasse)->id;
        $schluessel = Vorschau::ablegen(self::PDF, 'brief-vorschau.pdf', $userId);

        $antwort = $this->get(route('filament.verwaltung.pdf.vorschau', ['schluessel' => $schluessel]));
        $antwort->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Content-Disposition', 'inline; filename="brief-vorschau.pdf"');
        $this->assertSame(self::PDF, $antwort->getContent());

        $this->get(route('filament.verwaltung.pdf.vorschau', ['schluessel' => $schluessel, 'herunterladen' => 1]))
            ->assertHeader('Content-Disposition', 'attachment; filename="brief-vorschau.pdf"');
    }

    #[Test]
    public function andere_sehen_die_vorschau_nicht(): void
    {
        $schluessel = Vorschau::ablegen(self::PDF, 'brief-vorschau.pdf', 999999);
        $this->anmelden(Rolle::Kasse);

        $this->get(route('filament.verwaltung.pdf.vorschau', ['schluessel' => $schluessel]))->assertNotFound();
        $this->get(route('filament.verwaltung.pdf.vorschau', ['schluessel' => str_repeat('a', 40)]))->assertNotFound();
    }
}

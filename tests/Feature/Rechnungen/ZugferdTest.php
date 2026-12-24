<?php

declare(strict_types=1);

namespace Tests\Feature\Rechnungen;

use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Partner\Partnerverwaltung;
use App\Rechnungen\Leistungsarten;
use App\Rechnungen\Rechnungen;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * ZUGFeRD / Factur-X (Fachkonzept 7.9): Das Rechnungs-PDF trägt die Angaben zur eingebetteten Rechnung in seinen
 * XMP-Metadaten. Ist FUNDUS_ZUGFERD_AUSGABE gesetzt, legt der Test die Beispiele in diesem Ordner ab, damit man sie von
 * Hand mit einem Validator prüfen kann. Daten erfunden.
 */
final class ZugferdTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $firma;

    private int $anzeige;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->travelTo('2027-03-01 10:00');
        app(Geschaeftsjahre::class)->anlegen(2027);
        app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro', 'DE89370400440532013000');
        foreach (['verein.name' => 'Förderverein Test e. V.', 'verein.anschrift' => 'Schulweg 1, 68159 Mannheim', 'verein.steuernummer' => '38/123', 'verein.email' => 'kasse@example.org', 'verein.telefon' => '0621 123456'] as $k => $w) {
            app(Vereinsparameter::class)->festlegen($k, '2020-01-01', $w, grundlage: 'Satzung', kommentar: 'Test', heute: '2020-01-01');
        }
        $this->firma = app(Partnerverwaltung::class)->organisationAnlegen('2026-01-01', ['name' => 'Bäckerei Muster & Söhne'], email: 'rechnung@example.org', anschrift: ['strasse' => 'Marktplatz', 'hausnummer' => '2', 'plz' => '68161', 'ort' => 'Mannheim']);
        $this->anzeige = app(Leistungsarten::class)->anlegen('anzeige', '2026-01-01', 'Anzeige', '19.00', null, null);
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);
    }

    private function datei(int $rechnung, string $spalte): string
    {
        $sha = (string) DB::scalar("select v.sha256 from rechnung r join dokument_version v on v.dokument_id = r.{$spalte} where r.id = ?", [$rechnung]);

        return (string) Storage::disk('dokumente')->get(substr($sha, 0, 2).'/'.substr($sha, 2, 2).'/'.$sha);
    }

    /** @return array<string, array{string, ?string, bool}> */
    public static function faelle(): array
    {
        return [
            'kleinunternehmer' => ['kleinunternehmer', null, false],
            'regelbesteuert' => ['regelbesteuert', null, false],
            'storno' => ['regelbesteuert', null, true],
            'xrechnung' => ['regelbesteuert', '08222000-1234-56', false],
        ];
    }

    #[Test]
    #[DataProvider('faelle')]
    public function das_pdf_nennt_die_eingebettete_rechnung_in_seinen_metadaten(string $status, ?string $leitweg, bool $storno): void
    {
        if ($status === 'regelbesteuert') {
            app(Vereinsparameter::class)->festlegen('verein.registernummer', '2020-01-01', 'VR 999999', grundlage: 'Satzung', kommentar: 'Test', heute: '2020-01-01');
        }
        app(Vereinsparameter::class)->festlegen('rechnung.steuerstatus', '2020-01-01', $status, kommentar: 'Test', heute: '2020-01-01');
        $id = app(Rechnungen::class)->stellen($this->firma, '2027-02-01', '2027-02-28', [['leistungsart' => $this->anzeige, 'text' => 'Anzeige Festschrift', 'menge' => '3', 'einzelpreis' => '33.33']], $leitweg);
        if ($storno) {
            $id = app(Rechnungen::class)->stornieren($id, 'Testfall');
        }
        $pdf = $this->datei($id, 'dokument_id');
        $xml = $this->datei($id, 'xml_dokument_id');

        $this->assertStringContainsString('urn:factur-x:pdfa:CrossIndustryDocument:invoice:1p0#', $pdf);
        $this->assertStringContainsString('<fx:DocumentFileName>'.($leitweg === null ? 'factur-x.xml' : 'xrechnung.xml').'</fx:DocumentFileName>', $pdf);
        $this->assertStringContainsString('<fx:ConformanceLevel>'.($leitweg === null ? 'EN 16931' : 'XRECHNUNG').'</fx:ConformanceLevel>', $pdf);
        $this->assertStringContainsString('<pdfaid:part>3</pdfaid:part>', $pdf);

        $ordner = getenv('FUNDUS_ZUGFERD_AUSGABE');
        if (is_string($ordner) && $ordner !== '') {
            $name = $ordner.'/'.$this->dataName();
            file_put_contents($name.'.pdf', $pdf);
            file_put_contents($name.'.xml', $xml);
        }
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Listen;

use App\Berichte\Bericht;
use App\Berichte\Berichtsausgabe;
use App\Berichte\Tabelle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\Mitglieder\Partnerliste;
use App\Filament\Seiten\Verwaltung\Zugriffsprotokoll;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Listen-Export und Zugriffsprotokoll (Fachkonzept 18.3, 18.1). Daten erfunden. */
final class ListenexportTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $user = $this->mitZweitemFaktor($this->konto('Export'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung);
        $this->actingAs($user);
        Filament::setCurrentPanel('verwaltung');
        foreach (['Anna' => 'Export', 'Bert' => '=Formel'] as $vorname => $nachname) {
            app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => $vorname, 'nachname' => $nachname]);
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return Testable<Partnerliste>
     */
    private function export(array $data): Testable
    {
        return Livewire::test(Partnerliste::class)->callAction(TestAction::make('listeExportieren')->table(), $data + ['format' => 'csv', 'spalten' => ['anzeigename']]);
    }

    #[Test]
    #[DataProvider('formate')]
    public function jedes_format_laesst_sich_herunterladen(string $format): void
    {
        $this->export(['format' => $format])->assertHasNoActionErrors()->assertFileDownloaded('liste-partnerliste-'.now()->format('d-m-Y').'.'.$format);
        $z = DB::table('zugriffsprotokoll')->sole();
        $this->assertSame(['export', 2], [$z->art, (int) $z->anzahl]);
    }

    /** @return array<string, array{string}> */
    public static function formate(): array
    {
        return ['xlsx' => ['xlsx'], 'ods' => ['ods'], 'csv' => ['csv'], 'pdf' => ['pdf']];
    }

    #[Test]
    public function nur_gewaehlte_und_angebotene_spalten(): void
    {
        $this->export(['spalten' => ['anzeigename', 'partner_geheim']])->assertHasActionErrors();
        $this->assertSame(0, DB::table('zugriffsprotokoll')->count());

        // Sortiert wie die Liste
        $this->export(['spalten' => ['anzeigename']])
            ->assertFileDownloaded('liste-partnerliste-'.now()->format('d-m-Y').'.csv', "\xEF\xBB\xBFName\n\"Anna Export\"\n\"Bert =Formel\"\n");
    }

    #[Test]
    public function ab_der_schwelle_ist_der_zweck_pflicht(): void
    {
        app(Vereinsparameter::class)->festlegen('export.zweck_ab_personen', '2020-01-01', 1, kommentar: 'Test', heute: '2020-01-01');
        $this->export([])->assertHasActionErrors(['zweck']);
        $this->export(['zweck' => 'Einladung', 'empfaenger' => 'Druckerei'])->assertHasNoActionErrors();
        $this->assertSame(['Einladung', 'Druckerei'], array_values((array) DB::table('zugriffsprotokoll')->sole(['zweck', 'empfaenger'])));
    }

    #[Test]
    public function vorlage_wird_gemerkt(): void
    {
        $this->export(['speichern' => 'Nur Namen'])->assertHasNoActionErrors();
        $this->assertSame('["anzeigename"]', DB::table('exportvorlage')->where('bezeichnung', 'Nur Namen')->value('spalten'));
    }

    #[Test]
    public function das_protokoll_sieht_wer_darf_und_niemand_aendert_es(): void
    {
        $this->export([]);
        Livewire::test(Zugriffsprotokoll::class)->assertOk()->assertSee('Liste „Partner“');
        $this->expectException(QueryException::class);
        DB::table('zugriffsprotokoll')->delete();
    }

    #[Test]
    public function tabellen_haben_logo_und_suchfilter(): void
    {
        Storage::fake('dokumente');
        $bild = imagecreatetruecolor(60, 60);
        $png = (string) tempnam(sys_get_temp_dir(), 'logo');
        imagepng($bild, $png);
        $logo = app(Dokumente::class)->ablegen($png, 'logo.png', 'Logo', Eingangsweg::Upload, '2020-01-01', 'erscheinungsbild');
        app(Vereinsparameter::class)->festlegen('verein.logo', '2020-01-01', $logo, kommentar: 'Test', heute: '2020-01-01');
        $bericht = new Bericht('liste', 'Liste', '2026', [new Tabelle('Liste', [['Name', Tabelle::TEXT], ['Betrag', Tabelle::EURO]], [['Anna', 1.5], ['Bert', 2.0]])]);

        foreach (['xlsx' => 'xl/drawings/drawing1.xml', 'ods' => 'content.xml'] as $format => $teil) {
            $datei = (string) tempnam(sys_get_temp_dir(), 'liste');
            file_put_contents($datei, app(Berichtsausgabe::class)->tabelle($bericht, $format, now()->toDateString()));
            $zip = new \ZipArchive;
            $zip->open($datei);
            $this->assertNotFalse($zip->locateName($teil));
            if ($format === 'xlsx') {
                $this->assertStringContainsString('<autoFilter ref="A', (string) $zip->getFromName('xl/worksheets/sheet1.xml'));
            } else {
                $this->assertStringContainsString('table:display-filter-buttons="true"', (string) $zip->getFromName('content.xml'));
                $this->assertStringContainsString('draw:image', (string) $zip->getFromName('content.xml'));
            }
        }
    }

    #[Test]
    public function jede_spalte_im_pdf_hat_platz(): void
    {
        // Vorher blieb der ersten Spalte nichts übrig und Nummer und Name lagen übereinander (25.11.2026)
        $breiten = new \ReflectionMethod(Berichtsausgabe::class, 'breiten');
        $zeilen = [['1004', 'Frank & Birgit Abel', 'Mitglied (Altbestand)', 'sehr.lange.adresse@beispielverein.example.org']];
        $anteile = $breiten->invoke(null, new Tabelle('Liste', [['Nr.', Tabelle::TEXT], ['Name', Tabelle::TEXT], ['Mitgliedsart', Tabelle::TEXT], ['E-Mail', Tabelle::TEXT]], $zeilen));
        $this->assertCount(4, $anteile);
        $this->assertGreaterThanOrEqual(5.0, min($anteile));
        $this->assertGreaterThan($anteile[0], $anteile[1]);
    }
}

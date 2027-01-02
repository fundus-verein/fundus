<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Querverweise;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoauszuege;
use App\Kassenbuch\Kontoauszugansicht;
use App\Kassenbuch\PdfKontoauszuege;
use App\Models\Dokument;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Der Kontoauszug der Bank als PDF (Fachkonzept 10.7): hochladen, prüfen, speichern, Endsaldo als Kontoabgleich, und
 * der Weg zwischen PDF und Umsätzen in beide Richtungen.
 */
final class PdfKontoauszugTest extends TestCase
{
    use DatabaseTransactions;
    use ErfundeneKontoauszuege;
    use ErfundenePdfAuszuege;
    use MitRollen;

    private int $giro;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        Storage::fake('local');
        app(Geschaeftsjahre::class)->anlegen(2026);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2026-01-01', 'Testgiro', iban: 'DE02 1203 0000 0000 2020 51');

        $user = $this->mitZweitemFaktor($this->konto('Kassenwart'));
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->actingAs($user);
    }

    private function dienst(): PdfKontoauszuege
    {
        return app(PdfKontoauszuege::class);
    }

    private function hochladen(string ...$angaben): int
    {
        return $this->dienst()->hochladen(self::pdfDatei(self::pdfMitText(self::auszugszeilen(...$angaben))), 'auszug.pdf');
    }

    private function speichern(int $dokument, string $nummer = '3', string $von = '2026-02-27', string $bis = '2026-03-31', bool $abgleich = false, ?string $erklaerung = null, ?int $konto = null): int
    {
        return $this->dienst()->speichern($dokument, $konto ?? $this->giro, $nummer, 2026, $von, $bis, '1105.32', $abgleich, $erklaerung);
    }

    private function umsaetzeEinlesen(): void
    {
        $pfad = tempnam(sys_get_temp_dir(), 'test').'.xml';
        file_put_contents($pfad, self::camt053([
            ['tag' => '2026-02-27', 'betrag' => '100.00', 'name' => 'Max Beispiel', 'ref' => 'BANK-0'],
            ['tag' => '2026-03-05', 'betrag' => '1010.22', 'name' => 'Erika Beispiel', 'ref' => 'BANK-1'],
            ['tag' => '2026-03-31', 'betrag' => '-4.90', 'name' => 'Testbank', 'ref' => 'BANK-2'],
            ['tag' => '2026-04-01', 'betrag' => '7.00', 'name' => 'Späterer Umsatz', 'ref' => 'BANK-3'],
        ], '0.00'));
        app(Kontoauszuege::class)->einlesen($pfad, 'auszug.xml');
    }

    #[Test]
    public function offen_bis_geprueft_danach_mit_umsaetzen_verbunden(): void
    {
        $this->umsaetzeEinlesen();
        $dokument = $this->hochladen();
        $this->assertTrue(Dokument::liste()->findOrFail($dokument)->offen);
        $this->assertSame(0, DB::table('kontoauszug')->where('art', 'pdf')->count());

        $this->speichern($dokument, abgleich: true);

        $this->assertFalse(Dokument::liste()->findOrFail($dokument)->offen);
        $this->assertSame('0.00', DB::table('kontoabgleich')->where('stichtag', '2026-03-31')->value('differenz'));
        $auszug = Kontoauszugansicht::zumDokument($dokument)[0];
        $this->assertSame('3/2026', $auszug['auszugsnummer']);
        $this->assertSame(['Max Beispiel', 'Erika Beispiel', 'Testbank'], array_column($auszug['umsaetze'], 'gegenpartei_name'));
        // Aus der PDF entsteht kein Umsatz
        $this->assertSame(4, DB::table('kontoumsatz')->count());

        $html = Dokumentliste::ansicht($dokument)->render();
        $this->assertStringContainsString('name="dokumentvorschau"', $html);
        $this->assertStringContainsString('Erika Beispiel', $html);

        $umsatz = (int) DB::table('kontoumsatz')->where('bankreferenz', 'BANK-1')->value('id');
        $this->assertSame(Querverweise::dokument($dokument), Querverweise::auszugZumUmsatz($umsatz));
        $fenster = Kontoauszugansicht::zumUmsatz($umsatz);
        $this->assertNotNull($fenster);
        $this->assertStringContainsString('Nr. 3/2026 (PDF)', view('filament.teile.kontoumsatz-fenster', ['fenster' => $fenster])->render());

        // Nach dem Zeitraum: weiter zur Bankdatei
        $spaeter = (int) DB::table('kontoumsatz')->where('bankreferenz', 'BANK-3')->value('id');
        $this->assertSame(Querverweise::dokument((int) DB::table('kontoauszug')->where('art', 'camt')->value('dokument_id')), Querverweise::auszugZumUmsatz($spaeter));

        $this->assertNotNull(DB::selectOne('select fundus.dokument_klasse_fest(?) as grund', [$dokument])?->grund);
    }

    #[Test]
    public function fremde_iban_speichert_nichts(): void
    {
        try {
            $this->hochladen('3', '2026', '26.02.2026', '100,00', '31.03.2026', '1.105,32', self::MITGLIED_IBAN);
            $this->fail('Ein fremdes Konto darf nicht gehen.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('gibt es kein Geldkonto', $e->getMessage());
        }
        $this->assertSame(0, DB::table('dokument')->count());
    }

    #[Test]
    public function die_iban_im_pdf_schlaegt_die_auswahl(): void
    {
        $anderes = app(Geldkonten::class)->anlegen(Kontoart::Tagesgeld, '2026-01-01', 'Tagesgeld');
        $dokument = $this->hochladen();

        $this->expectExceptionMessage('Laut IBAN gehört der Auszug zum Konto „Testgiro“.');
        $this->speichern($dokument, konto: $anderes);
    }

    #[Test]
    public function jede_nummer_nur_einmal_und_luecken_fallen_auf(): void
    {
        $this->speichern($this->hochladen());
        $fuenf = $this->hochladen('5');
        $this->speichern($fuenf, '5', '2026-05-01', '2026-05-31');
        $this->assertSame([4], PdfKontoauszuege::fehlendeNummern($this->giro, 2026));

        $nochmal = $this->hochladen('3', '2026', '26.02.2026', '101,00');
        try {
            $this->speichern($nochmal);
            $this->fail('Nummer 3 gibt es schon.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Nr. 3/2026 ist für dieses Konto schon erfasst', $e->getMessage());
        }

        // Dieselbe Datei noch einmal: erfasste lehnt Fundus ab, eine noch offene verwendet es weiter
        $this->assertSame($nochmal, $this->hochladen('3', '2026', '26.02.2026', '101,00'));
        $this->expectExceptionMessage('ist schon als Kontoauszug erfasst');
        $this->hochladen('5');
    }

    #[Test]
    public function eine_differenz_braucht_eine_erklaerung_sonst_bleibt_alles_offen(): void
    {
        $dokument = $this->hochladen();
        try {
            DB::transaction(fn () => $this->speichern($dokument, abgleich: true));
            $this->fail('Ohne Erklärung geht es nicht.');
        } catch (QueryException $e) {
            $this->assertStringContainsString('kontoabgleich_differenz_erklaert', $e->getMessage());
        }
        $this->assertSame(0, DB::table('kontoauszug')->count());

        $this->speichern($dokument, abgleich: true, erklaerung: 'Umsätze werden noch eingelesen');
        $this->assertSame('1105.32', DB::table('kontoabgleich')->value('differenz'));
    }

    #[Test]
    public function die_datenbank_verlangt_vollstaendige_angaben(): void
    {
        $dokument = $this->hochladen();
        $this->expectExceptionMessage('kontoauszug_pdf_vollstaendig');
        DB::table('kontoauszug')->insert(['geldkonto_id' => $this->giro, 'dokument_id' => $dokument, 'art' => 'pdf', 'von' => '2026-03-01', 'bis' => '2026-03-31']);
    }

    #[Test]
    public function kasse_laedt_mehrere_hoch_und_prueft_sie_nacheinander(): void
    {
        $pdf = fn (string ...$a): UploadedFile => UploadedFile::fake()->createWithContent('auszug'.$a[0].'.pdf', self::pdfMitText(self::auszugszeilen(...$a)));
        $this->umsaetzeEinlesen();

        $seite = Livewire::test(Kontoumsatzliste::class)
            ->callAction(TestAction::make('einlesen')->table(), ['dateien' => [
                $pdf('4', '2026', '31.03.2026', '1.105,32', '30.04.2026', '1.112,32'), $pdf('3'),
            ]])
            ->assertHasNoActionErrors()
            // Ältester zuerst, alles vorbelegt
            ->assertSet('mountedActions.0.name', 'auszugPruefen')
            ->assertSchemaStateSet(['auszug_konto' => $this->giro, 'auszug_nummer' => '3', 'auszug_jahr' => 2026, 'auszug_endsaldo' => '1.105,32', 'auszug_abgleich' => true])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Kontoauszug Nr. 3/2026 erfasst')
            ->assertSet('mountedActions.0.name', 'auszugPruefen')
            ->assertSchemaStateSet(['auszug_nummer' => '4'])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $seite->assertNotified('Kontoauszug Nr. 4/2026 erfasst');

        $this->assertSame(2, DB::table('kontoauszug')->where('art', 'pdf')->count());
        $this->assertSame(2, DB::table('kontoabgleich')->where('differenz', 0)->count());
        $this->assertSame(1, DB::table('dokument')->where('titel', 'Kontoauszug Testgiro Nr. 3/2026 (PDF)')->count());
        $this->assertSame([], Storage::disk('local')->allFiles('hochladen'));
    }

    /** PDFs aus der Zeit davor sind meist schon Beleg und damit erledigt; sie lassen sich trotzdem verbinden */
    #[Test]
    public function schon_abgelegte_auszuege_nachtraeglich_erfassen(): void
    {
        $this->umsaetzeEinlesen();
        $ablegen = fn (string $titel, string ...$a): int => app(Dokumente::class)->ablegen(
            self::pdfDatei(self::pdfMitText(self::auszugszeilen(...$a))), 'alt.pdf', $titel, Eingangsweg::Upload, '2026-05-02', 'kontoauszug');
        $april = $ablegen('April', '4', '2026', '31.03.2026', '1.105,32', '30.04.2026', '1.112,32');
        $maerz = $ablegen('März');
        $jahr = (int) DB::table('geschaeftsjahr')->value('id');
        $beleg = app(Belege::class)->anlegen($jahr, 'kontoauszug', '2026-03-31', 'Testbank', null, $maerz);
        $this->assertFalse(Dokument::liste()->findOrFail($maerz)->offen);

        Livewire::withQueryParams(['reiter' => 'alle'])->test(Dokumentliste::class)
            ->removeTableFilters()
            ->selectTableRecords([$april, $maerz])
            ->callAction(TestAction::make('auszuegeErfassen')->table()->bulk())
            ->assertSchemaStateSet(['auszug_nummer' => '3'])
            ->callMountedAction()->assertHasNoActionErrors()
            ->assertSchemaStateSet(['auszug_nummer' => '4'])
            ->callMountedAction()->assertHasNoActionErrors();

        $this->assertSame([$maerz, $april], DB::table('kontoauszug')->where('art', 'pdf')->orderBy('von')->pluck('dokument_id')->all());
        $this->assertNull(DB::table('beleg')->where('id', $beleg)->value('storniert_am'));
        // Ein eigener Titel bleibt
        $this->assertSame('März', DB::table('dokument')->where('id', $maerz)->value('titel'));
    }

    #[Test]
    public function beim_einordnen_unter_dokumente(): void
    {
        $this->umsaetzeEinlesen();
        $dokument = app(Dokumente::class)->ablegen(self::pdfDatei(self::pdfMitText(self::auszugszeilen())), 'scan.pdf', 'Scan', Eingangsweg::Upload, '2026-04-02');

        Livewire::test(Dokumentliste::class)
            ->mountAction(TestAction::make('ansehen')->table($dokument))
            ->fillForm(['dokumentklasse' => 'kontoauszug'])
            ->assertSchemaStateSet(['auszug' => true, 'beleg' => false, 'auszug_nummer' => '3', 'auszug_von' => '2026-02-27', 'auszug_bis' => '2026-03-31'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Kontoauszug Nr. 3/2026 erfasst');

        $this->assertSame(1, DB::table('kontoauszug')->where('dokument_id', $dokument)->count());
        $this->assertSame(0, DB::table('beleg')->count());
        $this->assertFalse(Dokument::liste()->findOrFail($dokument)->offen);
    }
}

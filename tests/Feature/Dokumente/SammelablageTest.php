<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Dokumente\Sammelablage;
use App\Dokumente\Sammelergebnis;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Mehrere Dateien, Ordner und ZIP-Dateien auf einmal ablegen (Fachkonzept 11.7, 23.11.2026). Daten erfunden. */
final class SammelablageTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    /** @var list<string> */
    private array $aufraeumen = [];

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        foreach ($this->aufraeumen as $pfad) {
            @unlink($pfad);
        }
        parent::tearDown();
    }

    private static function pdf(string $kennung): string
    {
        return "%PDF-1.4\n% {$kennung}\n%%EOF\n";
    }

    private function datei(string $inhalt): string
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'sam');
        file_put_contents($pfad, $inhalt);

        return $this->aufraeumen[] = $pfad;
    }

    /** @param  array<string, string>  $eintraege  Name in der ZIP => Inhalt */
    private function zip(array $eintraege, ?string $kennwort = null): string
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'zip');
        $zip = new \ZipArchive;
        $zip->open($pfad, \ZipArchive::OVERWRITE);
        foreach ($eintraege as $name => $inhalt) {
            $zip->addFromString($name, $inhalt);
            if ($kennwort !== null) {
                $zip->setEncryptionName($name, \ZipArchive::EM_AES_256, $kennwort);
            }
        }
        $zip->close();

        return $this->aufraeumen[] = $pfad;
    }

    /** @param  list<array{pfad: string, name: string}>  $dateien */
    private function ablegen(array $dateien, ?string $titel = null): Sammelergebnis
    {
        return app(Sammelablage::class)->ablegen($dateien, Eingangsweg::Upload, '2027-02-01', titel: $titel);
    }

    /** @return list<string> */
    private function titel(Sammelergebnis $ergebnis): array
    {
        return array_values(DB::table('dokument')->whereIn('id', $ergebnis->angelegt)->orderBy('id')->pluck('titel')->map(fn (mixed $t): string => (string) $t)->all());
    }

    #[Test]
    public function mehrere_dateien_werden_einzelne_dokumente_im_eingang(): void
    {
        $ergebnis = $this->ablegen([
            ['pfad' => $this->datei(self::pdf('a')), 'name' => 'Rechnung Bäckerei.pdf'],
            ['pfad' => $this->datei(self::pdf('b')), 'name' => 'Quittung.PDF'],
        ], titel: 'gilt nur bei einer Datei');

        $this->assertSame(['Rechnung Bäckerei', 'Quittung'], $this->titel($ergebnis));
        $this->assertSame(['neu'], DB::table('dokument')->whereIn('id', $ergebnis->angelegt)->distinct()->pluck('status')->all());
        $this->assertSame('2 Dokumente abgelegt', $ergebnis->titel());
        $this->assertSame('', $ergebnis->bericht());
    }

    #[Test]
    public function bei_einer_datei_gilt_der_eigene_titel(): void
    {
        $ergebnis = $this->ablegen([['pfad' => $this->datei(self::pdf('c')), 'name' => 'scan0001.pdf']], titel: 'Brief vom Amt');

        $this->assertSame(['Brief vom Amt'], $this->titel($ergebnis));
    }

    #[Test]
    public function eine_zip_wird_entpackt_mit_ordner_vor_dem_titel(): void
    {
        $ergebnis = $this->ablegen([['pfad' => $this->zip([
            'Rechnungen 2027/Bäckerei Krause.pdf' => self::pdf('d'),
            'Rechnungen 2027/Getränke/Markt.pdf' => self::pdf('e'),
            '__MACOSX/Rechnungen 2027/._Bäckerei Krause.pdf' => 'beiwerk',
            'Rechnungen 2027/.DS_Store' => 'beiwerk',
        ]), 'name' => 'belege.zip']]);

        $this->assertSame(['Rechnungen 2027 › Bäckerei Krause', 'Rechnungen 2027 › Getränke › Markt'], $this->titel($ergebnis));
        $this->assertSame([], $ergebnis->uebersprungen, 'Beiwerk von macOS wird still übergangen');
        $this->assertSame('Bäckerei Krause.pdf', DB::table('dokument_version')->where('dokument_id', $ergebnis->angelegt[0])->value('dateiname'));
        $this->assertSame(0, DB::table('dokument_version')->where('mime', 'application/zip')->count(), 'Die ZIP selbst wird nicht abgelegt');
    }

    #[Test]
    public function namen_mit_pfadsprung_landen_nie_ausserhalb_des_arbeitsordners(): void
    {
        $falle = sys_get_temp_dir().'/fundus-zipslip-'.bin2hex(random_bytes(4)).'.pdf';
        $ergebnis = $this->ablegen([['pfad' => $this->zip([
            '../../../../'.ltrim($falle, '/') => self::pdf('f'),
            '/etc/fundus-absolut.pdf' => self::pdf('g'),
        ]), 'name' => 'boese.zip']]);

        $this->assertFileDoesNotExist($falle);
        $this->assertFileDoesNotExist('/etc/fundus-absolut.pdf');
        $this->assertCount(2, $ergebnis->angelegt, 'Abgelegt werden sie trotzdem, nur unter eigenem Namen');
        $this->assertStringNotContainsString('..', implode('|', $this->titel($ergebnis)));
    }

    #[Test]
    public function falsche_typen_verschachtelte_und_verschluesselte_zips_werden_gemeldet(): void
    {
        $innen = file_get_contents($this->zip(['x.pdf' => self::pdf('h')]));
        $ergebnis = $this->ablegen([
            ['pfad' => $this->zip(['Brief.pdf' => self::pdf('i'), 'Tabelle.xlsx' => 'PK-kein-pdf', 'innen.zip' => (string) $innen]), 'name' => 'gemischt.zip'],
            ['pfad' => $this->zip(['geheim.pdf' => self::pdf('j')], kennwort: 'geheim'), 'name' => 'verschluesselt.zip'],
        ]);

        $this->assertSame(['Brief'], $this->titel($ergebnis));
        $this->assertSame(['gemischt.zip › Tabelle.xlsx', 'gemischt.zip › innen.zip', 'verschluesselt.zip › geheim.pdf'], array_keys($ergebnis->uebersprungen));
        $this->assertStringContainsString('lassen sich nicht ablegen', $ergebnis->uebersprungen['gemischt.zip › Tabelle.xlsx']);
        $this->assertStringContainsString('Nicht abgelegt:', $ergebnis->bericht());
    }

    #[Test]
    public function eine_zip_bombe_wird_nicht_entpackt(): void
    {
        // 20 MB Nullen packen sich auf wenige KB: weit über der erlaubten Packrate
        $ergebnis = $this->ablegen([['pfad' => $this->zip(['bombe.pdf' => str_repeat("\0", 20 * 1024 * 1024)]), 'name' => 'bombe.zip']]);

        $this->assertSame([], $ergebnis->angelegt);
        $this->assertStringContainsString('Ungewöhnlich stark gepackt', $ergebnis->uebersprungen['bombe.zip › bombe.pdf']);
    }

    #[Test]
    public function mehr_als_zweihundert_dateien_werden_abgelehnt(): void
    {
        $eintraege = [];
        for ($i = 0; $i <= Sammelablage::ZIP_HOECHSTDATEIEN; $i++) {
            $eintraege["ordner/{$i}.pdf"] = self::pdf((string) $i);
        }

        $ergebnis = $this->ablegen([['pfad' => $this->zip($eintraege), 'name' => 'viele.zip']]);

        $this->assertSame([], $ergebnis->angelegt);
        $this->assertStringContainsString('mehr als 200 Dateien', $ergebnis->uebersprungen['viele.zip']);
    }

    #[Test]
    public function dieselbe_datei_wird_trotzdem_abgelegt_und_gemeldet(): void
    {
        $vorhanden = app(Dokumente::class)->ablegen($this->datei(self::pdf('k')), 'alt.pdf', 'Alt', Eingangsweg::Upload, '2027-01-01');

        $ergebnis = $this->ablegen([['pfad' => $this->datei(self::pdf('k')), 'name' => 'neu.pdf']]);

        $this->assertCount(1, $ergebnis->angelegt);
        $this->assertSame(['neu.pdf' => [$vorhanden]], $ergebnis->doppelt);
        $this->assertStringContainsString('wie Nr. '.$vorhanden, $ergebnis->bericht());
    }

    #[Test]
    public function der_dialog_legt_mehrere_dateien_und_eine_zip_ab(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Dokumentliste::class)
            ->callAction(TestAction::make('ablegen')->table(), [
                'dateien' => [
                    UploadedFile::fake()->createWithContent('Brief.pdf', self::pdf('l')),
                    UploadedFile::fake()->createWithContent('Belege.zip', (string) file_get_contents($this->zip(['Mai/Quittung.pdf' => self::pdf('m')]))),
                ],
                'eingangsweg' => 'Upload',
                'eingangsdatum' => '2027-02-01',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('2 Dokumente abgelegt');

        $this->assertSame(1, DB::table('dokument')->where('titel', 'Brief')->count());
        $this->assertSame(1, DB::table('dokument')->where('titel', 'Mai › Quittung')->count());
        $this->assertSame([], Storage::disk('local')->allFiles('hochladen'));
    }

    #[Test]
    public function titel_aus_dem_namen(): void
    {
        $this->assertSame('a › b › Rechnung', Sammelablage::titel('a/b/Rechnung.pdf'));
        $this->assertSame('etc › x', Sammelablage::titel('../../etc/x.pdf'));
        $this->assertSame('Ordner › README', Sammelablage::titel('Ordner\\README'));
        $this->assertSame('Dokument', Sammelablage::titel('../'));
    }
}

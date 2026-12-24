<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Console\Commands\KassenbuchStartwerte;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Startwerte;
use App\Kassenbuch\Tabellenformat\KassenbuchdatenLaden;
use App\Kassenbuch\Tabellenformat\KassenbuchTabelle;
use App\Kassenbuch\Tabellenformat\Tabellenformat;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\PendingCommand;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Leere Kassenbuch-Vorlage im Kassenbuch-Tabellenformat (Fachkonzept 10.8, 18.3) */
final class KassenbuchVorlageTest extends TestCase
{
    use DatabaseTransactions;
    use KleineKassenbuchvorlage;

    private string $verzeichnis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->verzeichnis = sys_get_temp_dir().'/fundus-test-'.bin2hex(random_bytes(4));
        mkdir($this->verzeichnis);

        // Startwerte aus dem Muster, Vereinsname und ein Eröffnungssaldo
        $muster = json_decode((string) file_get_contents(base_path(KassenbuchStartwerte::MUSTER)), true, flags: JSON_THROW_ON_ERROR);
        app(Startwerte::class)->einspielen($muster);
        app(Vereinsparameter::class)->festlegen('verein.name', '2026-01-01', 'Förderverein der Musterschule e. V.', grundlage: 'Satzung § 1', kommentar: 'Name gilt seit Gründung', heute: '2026-11-17');
        $giro = (int) collect(app(Geldkonten::class)->gueltigAm('2027-01-01'))->firstWhere('bezeichnung', 'Girokonto')?->id;
        $jahr = (int) app(Geschaeftsjahre::class)->zumDatum('2027-01-01')?->id;
        app(Geschaeftsjahre::class)->eroeffnungssaldo($jahr, $giro, '59483.78', 'Kontoauszug 12/2026');
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->verzeichnis.'/*') ?: []);
        rmdir($this->verzeichnis);
        parent::tearDown();
    }

    #[Test]
    public function xlsx_hat_die_drei_blaetter_und_die_spalten_des_formats(): void
    {
        $this->kleineKassenbuchvorlage();
        $mappe = $this->exportieren('xlsx');

        $this->assertSame(['Buchungen', 'Info', 'Listen'], $mappe->getSheetNames());
        $kopf = $mappe->getSheetByNameOrThrow('Buchungen')->rangeToArray('A1:L1')[0];
        $this->assertSame(array_column(Tabellenformat::SPALTEN, 'titel'), $kopf);
    }

    #[Test]
    #[Group('langsam')]
    public function auswahllisten_zeigen_auf_das_blatt_listen(): void
    {
        // Volle Größe wie in der Anwendung (die übrigen Tests nehmen eine kleine Vorlage)
        $mappe = $this->exportieren('xlsx');
        $pruefungen = $mappe->getSheetByNameOrThrow('Buchungen')->getDataValidationCollection();
        $bis = 1 + KassenbuchTabelle::LEERE_ZEILEN;

        $this->assertSame(Tabellenformat::LISTE_GELDKONTEN, $pruefungen["D2:D{$bis}"]->getFormula1());
        $this->assertSame(Tabellenformat::LISTE_KATEGORIEN, $pruefungen["H2:H{$bis}"]->getFormula1());
        $this->assertSame(Tabellenformat::LISTE_SPHAEREN, $pruefungen["I2:I{$bis}"]->getFormula1());
        $this->assertSame(Tabellenformat::LISTE_SCHLUESSEL, $pruefungen["J2:J{$bis}"]->getFormula1());
        $this->assertSame('warning', $pruefungen["D2:D{$bis}"]->getErrorStyle(), 'Fremde Werte nur warnen (10.8)');
        $this->assertSame('date', $pruefungen["B2:B{$bis}"]->getType());

        $listen = $mappe->getSheetByNameOrThrow('Listen');
        $geldkonten = $mappe->getNamedRange(Tabellenformat::LISTE_GELDKONTEN);
        $this->assertNotNull($geldkonten);
        $this->assertSame(['Girokonto', 'Kündigungsgeld', 'Barkasse', 'Geld unterwegs'], array_column($listen->rangeToArray('A2:A5'), 0));
        $this->assertContains('Standgebühren und Miete Feste', array_column($listen->rangeToArray('E2:E15'), 0));
        $this->assertSame('Fest', $listen->getCell('P2')->getValue());
        $this->assertSame('50 % Ideeller Bereich, 50 % Wirtschaftlicher Geschäftsbetrieb', $listen->getCell('R2')->getValue());
    }

    #[Test]
    public function info_nennt_verein_zeitraum_format_und_belegnummer(): void
    {
        $this->kleineKassenbuchvorlage();
        $info = $this->exportieren('xlsx')->getSheetByNameOrThrow('Info');
        $werte = [];
        foreach ($info->rangeToArray('A3:B10') as [$beschriftung, $wert]) {
            $werte[$beschriftung] = $wert;
        }

        $this->assertSame('Förderverein der Musterschule e. V.', $werte['Verein']);
        $this->assertSame('01.01.2027 bis 31.12.2027', $werte['Zeitraum']);
        $this->assertSame('Leere Vorlage', $werte['Art']);
        $this->assertSame('1', $werte['Formatversion']);
        $this->assertSame('2027-0001', $werte['Nächste Belegnummer']);
    }

    #[Test]
    public function bestaende_rechnet_die_tabelle_selbst(): void
    {
        $this->kleineKassenbuchvorlage();
        $mappe = $this->exportieren('xlsx');
        $buchungen = $mappe->getSheetByNameOrThrow('Buchungen');
        // Wie in Excel weitergeführt: zwei Zeilen eingetragen
        $buchungen->fromArray([['', '', '2027-0001', 'Girokonto', '', 'Zinsen', 186.40], ['', '', '2027-0002', 'Girokonto', '', 'Porto', -12.50]], null, 'A2');

        $info = $mappe->getSheetByNameOrThrow('Info');
        $giro = $this->zeileMit($info, 'Girokonto');
        $this->assertEqualsWithDelta(59483.78, $info->getCell("C{$giro}")->getCalculatedValue(), 0.001);
        $this->assertEqualsWithDelta(173.90, $info->getCell("D{$giro}")->getCalculatedValue(), 0.001);
        $this->assertEqualsWithDelta(59657.68, $info->getCell("E{$giro}")->getCalculatedValue(), 0.001);
        $gesamt = $this->zeileMit($info, 'Gesamtvermögen');
        $this->assertEqualsWithDelta(59657.68, $info->getCell("E{$gesamt}")->getCalculatedValue(), 0.001);
    }

    #[Test]
    #[Group('langsam')]
    public function ods_hat_denselben_aufbau_und_die_auswahllisten(): void
    {
        // Volle Größe wie in der Anwendung: OdsPruefungen setzt die Prüfung in jede leere Zeile
        $pfad = $this->verzeichnis.'/vorlage.ods';
        $befehl = $this->artisan('fundus:export', ['was' => 'kassenbuch', '--jahr' => '2027', '--format' => 'ods', '--datei' => $pfad]);
        $this->assertInstanceOf(PendingCommand::class, $befehl);
        $befehl->assertSuccessful()->run();

        $mappe = IOFactory::load($pfad);
        $this->assertSame(['Buchungen', 'Info', 'Listen'], $mappe->getSheetNames());
        $this->assertSame(array_column(Tabellenformat::SPALTEN, 'titel'), $mappe->getSheetByNameOrThrow('Buchungen')->rangeToArray('A1:L1')[0]);

        // Die Prüfungen setzt OdsPruefungen in content.xml ein
        $inhalt = $this->contentXml($pfad);
        $this->assertSame(6, substr_count($inhalt, '<table:content-validation '));
        $this->assertStringContainsString('of:cell-content-is-in-list(Liste_Geldkonten)', $inhalt);
        $this->assertSame(KassenbuchTabelle::LEERE_ZEILEN, substr_count($inhalt, 'table:content-validation-name="fundus2"'), 'Geldkonto in jeder leeren Zeile');
    }

    #[Test]
    public function ohne_geschaeftsjahr_gibt_es_keine_vorlage(): void
    {
        $befehl = $this->artisan('fundus:export', ['was' => 'kassenbuch', '--jahr' => '2031']);
        $this->assertInstanceOf(PendingCommand::class, $befehl);
        $befehl->expectsOutputToContain('nicht angelegt')
            ->assertFailed();
    }

    #[Test]
    public function startwerte_sind_wiederholbar(): void
    {
        $muster = json_decode((string) file_get_contents(base_path(KassenbuchStartwerte::MUSTER)), true, flags: JSON_THROW_ON_ERROR);
        $bericht = app(Startwerte::class)->einspielen($muster);

        $this->assertNotEmpty($bericht);
        foreach ($bericht as $zeile) {
            $this->assertStringContainsString('vorhanden, unverändert', $zeile);
        }
    }

    #[Test]
    public function startwerte_alles_oder_nichts(): void
    {
        $vorher = DB::table('geldkonto')->count();

        try {
            app(Startwerte::class)->einspielen([
                'gilt_ab' => '2027-01-01',
                'geldkonten' => [['bezeichnung' => 'Neues Konto', 'kontoart' => 'Girokonto']],
                'kategorien' => [['bezeichnung' => 'Kaputt', 'richtung' => 'Ausgabe', 'aufteilungsschluessel' => 'gibt es nicht']],
            ]);
            $this->fail('Fehler erwartet');
        } catch (\DomainException $fehler) {
            $this->assertStringContainsString('gibt es nicht', $fehler->getMessage());
        }

        $this->assertSame($vorher, DB::table('geldkonto')->count(), 'Das neue Konto wurde mit zurückgerollt.');
    }

    private function exportieren(string $format): Spreadsheet
    {
        $pfad = "{$this->verzeichnis}/vorlage.{$format}";
        $daten = app(KassenbuchdatenLaden::class)->fuerJahr('2027', new \DateTimeImmutable('2026-12-15 10:00'));
        app(KassenbuchTabelle::class)->speichern($daten, $pfad, $format === 'ods' ? 'ods' : 'xlsx');

        return IOFactory::load($pfad);
    }

    private function zeileMit(Worksheet $blatt, string $text): int
    {
        foreach ($blatt->getRowIterator() as $zeile) {
            if ($blatt->getCell('A'.$zeile->getRowIndex())->getValue() === $text) {
                return $zeile->getRowIndex();
            }
        }
        $this->fail("Zeile „{$text}“ nicht gefunden");
    }

    private function contentXml(string $pfad): string
    {
        $zip = new \ZipArchive;
        $zip->open($pfad);
        $inhalt = (string) $zip->getFromName('content.xml');
        $zip->close();

        return $inhalt;
    }
}

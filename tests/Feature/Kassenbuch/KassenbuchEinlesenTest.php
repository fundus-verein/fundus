<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Console\Commands\KassenbuchStartwerte;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Startwerte;
use App\Kassenbuch\Tabellenformat\Einlesepruefung;
use App\Kassenbuch\Tabellenformat\KassenbuchdatenLaden;
use App\Kassenbuch\Tabellenformat\KassenbuchTabelle;
use App\Kassenbuch\Tabellenformat\KassenbuchTabelleLesen;
use App\Kassenbuch\Tabellenformat\Pruefprotokoll;
use App\Kassenbuch\Tabellenformat\TabelleUngueltig;
use App\Kassenbuch\Tabellenformat\Zuordnungen;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\PendingCommand;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Rundreise: Fundus exportiert die Vorlage, die Kasse füllt sie in Excel oder LibreOffice aus,
 * Fundus liest sie wieder ein (Fachkonzept 10.8 Schritt 3, 18.3 "wieder einlesbar").
 */
final class KassenbuchEinlesenTest extends TestCase
{
    use DatabaseTransactions;
    use KleineKassenbuchvorlage;

    private string $verzeichnis;

    protected function setUp(): void
    {
        parent::setUp();
        $this->verzeichnis = sys_get_temp_dir().'/fundus-test-'.bin2hex(random_bytes(4));
        mkdir($this->verzeichnis);
        $this->kleineKassenbuchvorlage();
        $muster = json_decode((string) file_get_contents(base_path(KassenbuchStartwerte::MUSTER)), true, flags: JSON_THROW_ON_ERROR);
        app(Startwerte::class)->einspielen($muster);
    }

    protected function tearDown(): void
    {
        array_map(unlink(...), glob($this->verzeichnis.'/*') ?: []);
        rmdir($this->verzeichnis);
        parent::tearDown();
    }

    /** @return array<string, array{string}> */
    public static function formate(): array
    {
        return ['XLSX' => ['xlsx'], 'ODS' => ['ods']];
    }

    #[Test]
    #[DataProvider('formate')]
    public function rundreise_vorlage_ausfuellen_und_wieder_einlesen(string $format): void
    {
        $pfad = $this->ausgefuellteVorlage($format, [
            // Datum als echte Datumszelle, Betrag als Zahl
            [null, '2027-01-04', '2027-0001', 'Girokonto', 'Hausbank', 'Kontoführung Dezember', -7.50, 'Kontoführung', null, null, null, 'Ordner 1'],
            // Datum und Betrag als Text, wie ihn Menschen tippen
            [null, '15.01.2027', '2027-0002', 'Girokonto', 'Familie Muster', 'Spende Schulfest', '1.234,56', 'Spenden', null, null, 'Sommerfest 2027', null],
            // Kategorie mit Schlüssel "Fest" (50/50): wird auf Cent genau verteilt
            [null, '2027-06-20', '2027-0003', 'Barkasse', 'Stadt', 'Standgebühr', -25.01, 'Standgebühren und Miete Feste', null, null, null, null],
            // Geldtransfer: zwei Zeilen, Sphäre neutral, keine Kategorie
            [null, '2027-06-21', '2027-0004', 'Barkasse', null, 'Einzahlung Festkasse', -600.00, null, 'Neutral (Geldtransfer)', null, null, null],
            [null, '2027-06-21', '2027-0004', 'Girokonto', null, 'Einzahlung Festkasse', 600.00, null, 'Neutral (Geldtransfer)', null, null, null],
        ]);

        $gelesen = app(KassenbuchTabelleLesen::class)->lesen($pfad);
        $this->assertSame(1, $gelesen->formatversion);
        $this->assertSame('2027', $gelesen->geschaeftsjahr);
        $this->assertCount(5, $gelesen->zeilen, 'Leere Zeilen werden übersprungen');
        $this->assertSame('2027-01-15', $gelesen->zeilen[1]['werte']['buchungsdatum']);
        $this->assertSame('1234.56', $gelesen->zeilen[1]['werte']['betrag']);
        $this->assertSame('Sommerfest 2027', $gelesen->zeilen[1]['werte']['bezug']);

        $protokoll = app(Einlesepruefung::class)->pruefen($gelesen);
        $this->assertTrue($protokoll->allesBereit(), $this->meldungen($protokoll));
        $this->assertSame(['vermoegensverwaltung' => '-7.50'], $protokoll->zeilen[0]['aufteilung']);
        $this->assertSame(['ideell' => '1234.56'], $protokoll->zeilen[1]['aufteilung']);
        $this->assertSame(['ideell' => '-12.51', 'wirtschaftlich' => '-12.50'], $protokoll->zeilen[2]['aufteilung'], 'Rest-Cent an einen Anteil, Summe exakt');
        $this->assertSame(['Girokonto' => '1827.06', 'Barkasse' => '-625.01'], $protokoll->summeJeGeldkonto);
        $this->assertSame([], $protokoll->fehlendeBelegnummern);
    }

    #[Test]
    public function umbenannte_kategorie_landet_in_der_klaerung_bis_zur_zuordnung(): void
    {
        // Feste Uhr: Sonst liegt der Stichtag unten irgendwann über 30 Tage zurück, und Fundus verlangt eine Begründung (3.8)
        $this->travelTo('2027-01-15 10:00');
        // Die Vorlage wurde mit "Verwaltungskosten" exportiert; in der Tabelle steht ein frei
        // eingetragener Wert, und die Kategorie wird später umbenannt.
        $pfad = $this->ausgefuellteVorlage('xlsx', [
            [null, '2027-02-01', '2027-0001', 'Girokonto', 'Post', 'Briefmarken', -17.00, 'Porto', null, null, null, null],
            [null, '2027-03-01', '2027-0002', 'Girokonto', 'Post', 'Briefmarken', -8.50, 'Porto', null, null, null, null],
        ]);

        $erste = app(Einlesepruefung::class)->pruefen(app(KassenbuchTabelleLesen::class)->lesen($pfad));
        $this->assertSame(['klaerung' => 2], array_filter($erste->anzahl()));
        $this->assertSame(['kategorie' => ['Porto']], $erste->unbekannt, 'Jeder unbekannte Wert erscheint einmal');

        // Einmal zuordnen: gilt für alle Zeilen und wird gespeichert
        app(Zuordnungen::class)->festlegen('kategorie', 'Porto', 'Verwaltungskosten', '2027-01-01');
        $zweite = app(Einlesepruefung::class)->pruefen(app(KassenbuchTabelleLesen::class)->lesen($pfad));
        $this->assertTrue($zweite->allesBereit(), $this->meldungen($zweite));
        $this->assertSame(['ideell' => '-17.00'], $zweite->zeilen[0]['aufteilung']);

        // Umbenennung der Zielkategorie zerstört die Zuordnung nicht (gespeichert ist die ID)
        $id = app(Buchungskategorien::class)->idZurBezeichnung('Verwaltungskosten', '2027-01-01');
        $this->assertNotNull($id);
        app(Buchungskategorien::class)->fortschreiben($id, '2027-02-15', ['bezeichnung' => 'Verwaltung und Porto']);
        $dritte = app(Einlesepruefung::class)->pruefen(app(KassenbuchTabelleLesen::class)->lesen($pfad));
        $this->assertTrue($dritte->allesBereit(), $this->meldungen($dritte));
    }

    #[Test]
    public function fehler_und_luecken_stehen_im_protokoll(): void
    {
        $pfad = $this->ausgefuellteVorlage('xlsx', [
            [null, '2026-12-31', '2027-0001', 'Girokonto', null, 'Altjahr', 10.00, 'Spenden', null, null, null, null],
            [null, '2027-01-10', '2027-0003', 'Girokonto', null, null, 10.00, 'Spenden', null, null, null, null],
            [null, '2027-01-11', '2027-0004', 'Girokonto', null, 'Beides', 10.00, 'Spenden', 'Ideeller Bereich', 'Fest', null, null],
            [null, '2027-01-12', '2027-0005', 'Girokonto', null, 'ohne Kategorie', 10.00, null, null, null, null, null],
        ]);

        $p = app(Einlesepruefung::class)->pruefen(app(KassenbuchTabelleLesen::class)->lesen($pfad));

        $this->assertSame('fehler', $p->zeilen[0]['status']);
        $this->assertStringContainsString('nicht im Geschäftsjahr', $p->zeilen[0]['meldungen'][0]);
        $this->assertSame('fehler', $p->zeilen[1]['status']);
        $this->assertContains('Verwendungszweck fehlt', $p->zeilen[1]['meldungen']);
        $this->assertSame('klaerung', $p->zeilen[2]['status']);
        $this->assertStringContainsString('nur eins', $p->zeilen[2]['meldungen'][0]);
        $this->assertSame('klaerung', $p->zeilen[3]['status']);
        $this->assertSame(['2027-0002'], $p->fehlendeBelegnummern);
    }

    #[Test]
    public function eine_fremde_datei_wird_abgewiesen(): void
    {
        $pfad = $this->verzeichnis.'/fremd.xlsx';
        $mappe = new Spreadsheet;
        $mappe->getActiveSheet()->setTitle('Tabelle1')->setCellValue('A1', 'Datum');
        IOFactory::createWriter($mappe, 'Xlsx')->save($pfad);

        $this->expectException(TabelleUngueltig::class);
        $this->expectExceptionMessage('Blatt „Info“ fehlt');
        app(KassenbuchTabelleLesen::class)->lesen($pfad);
    }

    #[Test]
    public function befehl_zeigt_das_protokoll_und_speichert_zuordnungen(): void
    {
        $pfad = $this->ausgefuellteVorlage('xlsx', [
            [null, '2027-02-01', '2027-0001', 'Girokonto', 'Post', 'Briefmarken', -17.00, 'Porto', null, null, null, null],
        ]);

        $befehl = $this->artisan('fundus:import', ['was' => 'kassenbuch', 'datei' => $pfad, '--zuordnen' => ['kategorie:Porto=Verwaltungskosten']]);
        $this->assertInstanceOf(PendingCommand::class, $befehl);
        $befehl->expectsOutputToContain('Zuordnung gespeichert')
            ->expectsOutputToContain('1 bereit, 0 zur Klärung, 0 fehlerhaft')
            ->assertSuccessful()
            ->run();

        $this->assertSame((int) app(Buchungskategorien::class)->idZurBezeichnung('Verwaltungskosten', '2027-01-01'), app(Zuordnungen::class)->ziel('kategorie', 'Porto'));
    }

    #[Test]
    public function verteilen_ist_centgenau(): void
    {
        $this->assertSame(['wirtschaftlich' => '60.01', 'ideell' => '40.00'], Einlesepruefung::verteilen('100.01', ['ideell' => 40.0, 'wirtschaftlich' => 60.0]));
        $this->assertSame(['ideell' => '33.34', 'vermoegensverwaltung' => '33.33', 'wirtschaftlich' => '33.33'], Einlesepruefung::verteilen('100.00', ['wirtschaftlich' => 33.33, 'ideell' => 33.34, 'vermoegensverwaltung' => 33.33]));
        $this->assertSame(['ideell' => '-0.01', 'wirtschaftlich' => '0.00'], Einlesepruefung::verteilen('-0.01', ['ideell' => 50.0, 'wirtschaftlich' => 50.0]));
    }

    #[Test]
    public function betraege_und_daten_in_menschlicher_schreibweise(): void
    {
        $this->assertSame('1234.56', KassenbuchTabelleLesen::betrag('1.234,56'));
        $this->assertSame('-12.50', KassenbuchTabelleLesen::betrag('-12,50 €'));
        $this->assertSame('12.50', KassenbuchTabelleLesen::betrag('12.5'));
        $this->assertSame('0.30', KassenbuchTabelleLesen::betrag(0.1 + 0.2));
        $this->assertSame('2027-03-05', KassenbuchTabelleLesen::datum('05.03.2027'));
        $this->assertSame('2027-03-05', KassenbuchTabelleLesen::datum('5.3.2027'));
        $this->assertSame('2027-03-05', KassenbuchTabelleLesen::datum(Date::PHPToExcel(new \DateTimeImmutable('2027-03-05'))));

        $this->expectException(\InvalidArgumentException::class);
        KassenbuchTabelleLesen::datum('31.02.2027');
    }

    /**
     * Exportiert die leere Vorlage und füllt sie aus, wie es die Kasse tun würde.
     *
     * @param  list<list<mixed>>  $zeilen  Werte in Spaltenreihenfolge A bis L; Datum als JJJJ-MM-TT wird zur Datumszelle
     */
    private function ausgefuellteVorlage(string $format, array $zeilen): string
    {
        $pfad = "{$this->verzeichnis}/kassenbuch.{$format}";
        $daten = app(KassenbuchdatenLaden::class)->fuerJahr('2027', new \DateTimeImmutable('2026-12-15'));
        app(KassenbuchTabelle::class)->speichern($daten, $pfad, $format === 'ods' ? 'ods' : 'xlsx');

        $mappe = IOFactory::load($pfad);
        $blatt = $mappe->getSheetByNameOrThrow('Buchungen');
        foreach ($zeilen as $i => $werte) {
            foreach ($werte as $s => $wert) {
                if ($wert === null) {
                    continue;
                }
                $zelle = chr(ord('A') + $s).($i + 2);
                if (is_string($wert) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $wert) === 1) {
                    $blatt->setCellValue($zelle, Date::PHPToExcel(new \DateTimeImmutable($wert)));
                } else {
                    $blatt->setCellValueExplicit($zelle, $wert, is_string($wert) ? 's' : 'n');
                }
            }
        }
        IOFactory::createWriter($mappe, $format === 'ods' ? 'Ods' : 'Xlsx')->save($pfad);
        $mappe->disconnectWorksheets();

        return $pfad;
    }

    private function meldungen(Pruefprotokoll $p): string
    {
        return implode("\n", array_map(fn (array $z): string => "Zeile {$z['zeile']}: ".implode('; ', $z['meldungen']), $p->zeilen));
    }
}

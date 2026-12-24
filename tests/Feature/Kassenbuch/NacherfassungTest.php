<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Console\Commands\KassenbuchStartwerte;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Kontoauszuege;
use App\Kassenbuch\Nacherfassung;
use App\Kassenbuch\Startwerte;
use App\Kassenbuch\Tabellenformat\Einlesepruefung;
use App\Kassenbuch\Tabellenformat\GeleseneTabelle;
use App\Kassenbuch\Tabellenformat\KassenbuchdatenLaden;
use App\Kassenbuch\Tabellenformat\KassenbuchTabelle;
use App\Kassenbuch\Tabellenformat\Pruefprotokoll;
use App\Kassenbuch\Tabellenformat\Zuordnungen;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Nacherfassung 2027 (Fachkonzept 10.8 Schritt 3): Die geprüfte Excel-Tabelle wird gebucht.
 * Bankzeilen gehen an die eingelesenen Kontoumsätze, Barkasse und Konten ohne Auszug bekommen
 * von Hand erfasste Umsätze. Eine Belegnummer = eine Buchung, die sich die Nummer merkt.
 */
final class NacherfassungTest extends TestCase
{
    use DatabaseTransactions;
    use ErfundeneKontoauszuege;
    use KleineKassenbuchvorlage;
    use MitRollen;

    private int $giro;

    protected function setUp(): void
    {
        parent::setUp();

        // Uhr festhalten: Die Tests arbeiten mit festen Daten rund um den 1.1.2027. Ohne feste Uhr werden sie rot,
        // sobald diese mehr als 30 Tage zurückliegen (Begründungspflicht bei Rückwirkung, Fachkonzept 3.8).
        $this->travelTo('2026-12-15 10:00');
        Storage::fake('dokumente');
        $this->kleineKassenbuchvorlage();
        $muster = json_decode((string) file_get_contents(base_path(KassenbuchStartwerte::MUSTER)), true, flags: JSON_THROW_ON_ERROR);
        app(Startwerte::class)->einspielen($muster);
        $this->giro = (int) DB::table('geldkonto_zustand')->where('bezeichnung', 'Girokonto')->value('geldkonto_id');
        app(Geldkonten::class)->fortschreiben($this->giro, '2027-01-01', ['iban' => self::VEREIN_IBAN]);
    }

    /**
     * Zeile der Tabelle: Datum, Belegnummer, Konto, Gegenseite, Zweck, Betrag, Kategorie, Sphäre
     *
     * @return array{zeile: int, werte: array<string, string|null>, fehler: list<string>}
     */
    private static function zeile(int $nr, string $tag, string $beleg, string $konto, ?string $gegenseite, string $zweck, string $betrag, ?string $kategorie, ?string $sphaere = null): array
    {
        return ['zeile' => $nr, 'fehler' => [], 'werte' => [
            'buchungskennung' => null, 'buchungsdatum' => $tag, 'belegnummer' => $beleg, 'geldkonto' => $konto,
            'gegenseite' => $gegenseite, 'verwendungszweck' => $zweck, 'betrag' => $betrag, 'kategorie' => $kategorie,
            'sphaere' => $sphaere, 'aufteilungsschluessel' => null, 'bezug' => null, 'bemerkung' => null,
        ]];
    }

    /** @param  list<array{zeile: int, werte: array<string, string|null>, fehler: list<string>}>  $zeilen */
    private function protokoll(array $zeilen): Pruefprotokoll
    {
        return app(Einlesepruefung::class)->pruefen(new GeleseneTabelle(1, '2027', [], $zeilen));
    }

    /** Januar laut Bank: Beitrag, Kontoführung, Bareinzahlung */
    private function januarEinlesen(): void
    {
        app(Kontoauszuege::class)->einlesen($this->datei(self::camt053([
            ['tag' => '2027-01-04', 'betrag' => '10.22', 'name' => 'Erika Beispiel', 'iban' => self::MITGLIED_IBAN, 'zweck' => 'Beitrag 2027', 'ref' => 'B-1'],
            ['tag' => '2027-01-29', 'betrag' => '-7.50', 'name' => 'Testbank', 'zweck' => 'Kontoführung', 'ref' => 'B-2'],
            ['tag' => '2027-01-20', 'betrag' => '80.00', 'name' => 'Verein', 'zweck' => 'Bareinzahlung', 'ref' => 'B-3'],
            ['tag' => '2027-01-30', 'betrag' => '50.00', 'name' => 'Max Muster', 'zweck' => 'Spende', 'ref' => 'B-4'],
        ])), 'januar.xml');
    }

    private function datei(string $inhalt): string
    {
        $pfad = tempnam(sys_get_temp_dir(), 'test').'.xml';
        file_put_contents($pfad, $inhalt);

        return $pfad;
    }

    /** @return list<array{zeile: int, werte: array<string, string|null>, fehler: list<string>}> */
    private function tabelle(): array
    {
        return [
            self::zeile(2, '2027-01-04', '2027-0001', 'Girokonto', 'Erika Beispiel', 'Beitrag 2027', '10.22', 'Mitgliedsbeiträge'),
            self::zeile(3, '2027-01-15', '2027-0002', 'Barkasse', null, 'Kuchenverkauf', '120.00', 'Spenden'),
            // Geldtransfer: zwei Zeilen, Sphäre neutral, keine Kategorie
            self::zeile(4, '2027-01-20', '2027-0003', 'Barkasse', null, 'Bareinzahlung', '-80.00', null, 'Neutral (Geldtransfer)'),
            self::zeile(5, '2027-01-20', '2027-0003', 'Girokonto', null, 'Bareinzahlung', '80.00', null, 'Neutral (Geldtransfer)'),
            self::zeile(6, '2027-01-29', '2027-0004', 'Girokonto', 'Testbank', 'Kontoführung', '-7.50', 'Kontoführung'),
        ];
    }

    #[Test]
    public function bucht_die_tabelle_mit_den_eingelesenen_umsaetzen(): void
    {
        $this->januarEinlesen();

        $ergebnis = app(Nacherfassung::class)->buchen($this->protokoll($this->tabelle()), 'kassenbuch-2027.xlsx');

        $this->assertSame([4, [], []], [$ergebnis->gebucht, $ergebnis->schonNacherfasst, $ergebnis->klaerung]);
        $this->assertSame(1, $ergebnis->offeneUmsaetze, 'Die Spende vom 30.01. steht nicht in der Tabelle');

        $buchung = fn (string $beleg): \stdClass => DB::table('buchung')->where('nacherfasst_belegnummer', $beleg)->sole();
        $this->assertSame(['Einnahme/Ausgabe', 'erfasst'], [$buchung('2027-0001')->buchungsart, $buchung('2027-0001')->status]);
        $this->assertSame('Geldtransfer', $buchung('2027-0003')->buchungsart);
        $this->assertSame(0, DB::table('buchung_zeile')->where('buchung_id', $buchung('2027-0003')->id)->count());

        // Bankzeilen an die eingelesenen Umsätze, die Barkasse von Hand
        $umsatz = fn (string $beleg): \stdClass => DB::table('kontoumsatz as u')->join('buchung_kontoumsatz as bk', 'bk.kontoumsatz_id', '=', 'u.id')
            ->where('bk.buchung_id', $buchung($beleg)->id)->orderBy('u.betrag')->select('u.*')->firstOrFail();
        $this->assertSame(['Import', 'B-1'], [$umsatz('2027-0001')->herkunft, $umsatz('2027-0001')->bankreferenz]);
        $this->assertSame(['manuell', 'Kuchenverkauf'], [$umsatz('2027-0002')->herkunft, $umsatz('2027-0002')->verwendungszweck]);
        $this->assertSame(2, DB::table('buchung_kontoumsatz')->where('buchung_id', $buchung('2027-0003')->id)->count());

        // Im Änderungsprotokoll steht die Herkunft „Nacherfassung“ mit der Datei
        $eintrag = DB::table('aenderungsprotokoll')->where('tabelle', 'buchung')->where('datensatz', (string) $buchung('2027-0002')->id)->first();
        $this->assertNotNull($eintrag);
        $this->assertSame(['Nacherfassung', 'Import', 'kassenbuch-2027.xlsx'], [$eintrag->aenderungsart, $eintrag->quelle, $eintrag->bezug]);
    }

    #[Test]
    public function dieselbe_tabelle_noch_einmal_bucht_nichts_doppelt(): void
    {
        $this->januarEinlesen();
        app(Nacherfassung::class)->buchen($this->protokoll($this->tabelle()), 'kassenbuch-2027.xlsx');

        // Im Februar kommt eine Zeile dazu; die Januarzeilen sind schon da
        $zeilen = [...$this->tabelle(), self::zeile(7, '2027-02-02', '2027-0005', 'Barkasse', null, 'Porto', '-5.00', 'Verwaltungskosten')];
        $ergebnis = app(Nacherfassung::class)->buchen($this->protokoll($zeilen), 'kassenbuch-2027.xlsx');

        $this->assertSame(1, $ergebnis->gebucht);
        $this->assertSame(['2027-0001', '2027-0002', '2027-0003', '2027-0004'], $ergebnis->schonNacherfasst);
        $this->assertSame(5, DB::table('buchung')->count());
    }

    #[Test]
    public function was_nicht_passt_kommt_auf_die_klaerungsliste_der_rest_wird_gebucht(): void
    {
        $this->januarEinlesen();
        $zeilen = [
            // Betrag anders als auf dem Auszug
            self::zeile(2, '2027-01-04', '2027-0001', 'Girokonto', 'Erika Beispiel', 'Beitrag 2027', '10.00', 'Mitgliedsbeiträge'),
            // Barkasse ginge ins Minus: lehnt die Datenbank ab (I48)
            self::zeile(3, '2027-01-10', '2027-0002', 'Barkasse', null, 'Porto', '-30.00', 'Verwaltungskosten'),
            // Unbekannte Kategorie: schon im Prüfprotokoll zur Klärung
            self::zeile(4, '2027-01-29', '2027-0003', 'Girokonto', 'Testbank', 'Kontoführung', '-7.50', 'Bankgebühren alt'),
            // Zeilen eines Belegs an verschiedenen Tagen
            self::zeile(5, '2027-01-15', '2027-0004', 'Barkasse', null, 'Kuchen', '60.00', 'Spenden'),
            self::zeile(6, '2027-01-16', '2027-0004', 'Barkasse', null, 'Kuchen', '60.00', 'Spenden'),
            self::zeile(7, '2027-01-30', '2027-0005', 'Girokonto', 'Max Muster', 'Spende', '50.00', 'Spenden'),
        ];

        $ergebnis = app(Nacherfassung::class)->buchen($this->protokoll($zeilen), 'k.xlsx');

        $this->assertSame(1, $ergebnis->gebucht);
        $meldungen = array_column($ergebnis->klaerung, 'meldung', 'beleg');
        $this->assertEqualsCanonicalizing(['2027-0001', '2027-0002', '2027-0003', '2027-0004'], array_keys($meldungen));
        $this->assertStringContainsString('keinen offenen Kontoumsatz über 10,00 €', $meldungen['2027-0001']);
        $this->assertStringContainsString('Barkasse', $meldungen['2027-0002']);
        $this->assertStringContainsString('noch nicht bereit', $meldungen['2027-0003']);
        $this->assertStringContainsString('verschiedene Daten', $meldungen['2027-0004']);
        $this->assertSame(0, DB::table('kontoumsatz')->where('herkunft', 'manuell')->count(), 'Abgelehnte Belege hinterlassen nichts');
    }

    #[Test]
    public function probelauf_zeigt_das_ergebnis_und_aendert_nichts(): void
    {
        $this->januarEinlesen();
        $vorher = DB::table('aenderungsprotokoll')->count();

        $ergebnis = app(Nacherfassung::class)->probelauf($this->protokoll($this->tabelle()), 'k.xlsx');

        $this->assertSame(4, $ergebnis->gebucht);
        $this->assertSame(0, DB::table('buchung')->count());
        $this->assertSame($vorher, DB::table('aenderungsprotokoll')->count());
    }

    #[Test]
    public function die_belegnummer_aus_der_tabelle_aendert_sich_nie(): void
    {
        app(Nacherfassung::class)->buchen($this->protokoll([self::zeile(2, '2027-01-15', '2027-0002', 'Barkasse', null, 'Kuchenverkauf', '120.00', 'Spenden')]), 'k.xlsx');

        $this->expectExceptionMessage('ändert sich nie');
        DB::table('buchung')->update(['nacherfasst_belegnummer' => '2027-0099']);
    }

    /** Vorlage aus Fundus, in „Excel“ ausgefüllt: eine Barkassen-Zeile mit der angegebenen Kategorie */
    private function ausgefuellt(string $kategorie): \Closure
    {
        $pfad = tempnam(sys_get_temp_dir(), 'kb').'.xlsx';
        app(KassenbuchTabelle::class)->speichern(app(KassenbuchdatenLaden::class)->fuerJahr('2027', new \DateTimeImmutable('2026-12-15')), $pfad, 'xlsx');
        $mappe = IOFactory::load($pfad);
        $blatt = $mappe->getSheetByNameOrThrow('Buchungen');
        foreach (['B2' => Date::PHPToExcel(new \DateTimeImmutable('2027-01-15')), 'C2' => '2027-0001', 'D2' => 'Barkasse', 'F2' => 'Kuchenverkauf', 'G2' => 120, 'H2' => $kategorie] as $zelle => $wert) {
            $blatt->setCellValue($zelle, $wert);
        }
        IOFactory::createWriter($mappe, 'Xlsx')->save($pfad);

        return fn (): UploadedFile => UploadedFile::fake()->createWithContent('kassenbuch-2027.xlsx', (string) file_get_contents($pfad));
    }

    private function kasseImDialog(): void
    {
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('local');
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);
    }

    #[Test]
    public function kasse_erfasst_die_excel_tabelle_in_der_oberflaeche_nach(): void
    {
        $this->kasseImDialog();
        $datei = $this->ausgefuellt('Spenden');

        Livewire::test(Buchungsliste::class)
            ->mountAction(TestAction::make('nacherfassen')->table())
            ->fillForm(['datei' => $datei()], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertNotified('1 Beleg nacherfasst');
        $this->assertSame('2027-0001', DB::table('buchung')->value('nacherfasst_belegnummer'));
        $this->assertStringContainsString('nacherfasst, Beleg-Nr. 2027-0001', Buchungsliste::ansicht((int) DB::table('buchung')->value('id'))->render());
        $this->assertSame([], Storage::disk('local')->allFiles('hochladen'));

        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('nacherfassen')->table(), ['datei' => $datei()])
            ->assertNotified('0 Belege nacherfasst');
        $this->assertSame(1, DB::table('buchung')->count());
    }

    #[Test]
    public function unbekannte_kategorie_wird_im_dialog_zugeordnet_und_gemerkt(): void
    {
        $this->kasseImDialog();
        $datei = $this->ausgefuellt('Kuchen alt');
        $spenden = (int) DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Spenden')->value('buchungskategorie_id');

        // Ohne Auswahl: zur Klärung, nichts gebucht, nichts gespeichert
        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('nacherfassen')->table(), ['datei' => $datei()])
            ->assertNotified('0 Belege nacherfasst');
        $this->assertSame(0, DB::table('buchung')->count());

        // Die Vorschau rechnet mit der Auswahl, speichert sie aber nicht
        $dialog = Livewire::test(Buchungsliste::class)
            ->mountAction(TestAction::make('nacherfassen')->table())
            ->fillForm(['datei' => $datei()], 'mountedActionSchema0')
            ->fillForm(['zuordnung' => ['kategorie' => [0 => (string) $spenden]]], 'mountedActionSchema0');
        $this->assertFalse(DB::table('kassenbuch_zuordnung')->exists());

        $dialog->callMountedAction()->assertNotified('1 Beleg nacherfasst');
        $this->assertSame($spenden, app(Zuordnungen::class)->ziel('kategorie', 'Kuchen alt'));
        $this->assertSame($spenden, (int) DB::table('buchung_zeile')->value('buchungskategorie_id'));
    }

    #[Test]
    public function ziele_einer_art_im_geschaeftsjahr(): void
    {
        $ziele = app(Zuordnungen::class)->ziele('geldkonto', '2027-01-01', '2028-01-01');
        $this->assertContains('Barkasse', $ziele);
        $this->assertArrayHasKey('ideell', app(Zuordnungen::class)->ziele('sphaere', '2027-01-01', '2028-01-01'));
    }
}

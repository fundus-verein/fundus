<?php

declare(strict_types=1);

namespace Tests\Feature\Rechnungen;

use App\Beitraege\Mitgliedskonto;
use App\Beitraege\Zahlungseingaenge;
use App\Filament\Seiten\Rechnungen\Leistungsartenliste;
use App\Filament\Seiten\Rechnungen\Leistungsvereinbarungsliste;
use App\Filament\Seiten\Rechnungen\Rechnungsliste;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Partner\Partnerverwaltung;
use App\Rechnungen\Girocodeerzeugung;
use App\Rechnungen\Leistungsarten;
use App\Rechnungen\Leistungsvereinbarungen;
use App\Rechnungen\Rechnungen;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Ausgangsrechnungen (Fachkonzept 7.9, I22). Daten erfunden. */
final class RechnungenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Rechnungen $rechnungen;

    private int $firma;

    private int $anzeige;

    private int $giro;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->travelTo('2027-03-01 10:00');
        app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro', 'DE89370400440532013000');
        foreach (['verein.name' => 'Förderverein Test e. V.', 'verein.anschrift' => 'Schulweg 1, 68159 Mannheim', 'verein.steuernummer' => '38/123', 'verein.email' => 'kasse@example.org'] as $k => $w) {
            app(Vereinsparameter::class)->festlegen($k, '2020-01-01', $w, grundlage: 'Satzung', kommentar: 'Test', heute: '2020-01-01');
        }
        $this->rechnungen = app(Rechnungen::class);
        $this->firma = app(Partnerverwaltung::class)->organisationAnlegen('2026-01-01', ['name' => 'Bäckerei Muster & Söhne'], anschrift: ['strasse' => 'Marktplatz', 'hausnummer' => '2', 'plz' => '68161', 'ort' => 'Mannheim']);
        $this->anzeige = app(Leistungsarten::class)->anlegen('anzeige', '2026-01-01', 'Anzeige', '19.00', null, null);
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);
        Filament::setCurrentPanel('verwaltung');
    }

    private function steuerstatus(string $wert): void
    {
        app(Vereinsparameter::class)->festlegen('rechnung.steuerstatus', '2020-01-01', $wert, kommentar: 'Test', heute: '2020-01-01');
    }

    private function rechnung(string $preis = '100.00', string $menge = '1'): int
    {
        return $this->rechnungen->stellen($this->firma, '2027-02-01', '2027-02-28', [['leistungsart' => $this->anzeige, 'text' => 'Anzeige Festschrift', 'menge' => $menge, 'einzelpreis' => $preis]]);
    }

    private function xml(int $id): string
    {
        $sha = (string) DB::scalar('select v.sha256 from rechnung r join dokument_version v on v.dokument_id = r.xml_dokument_id where r.id = ?', [$id]);

        return (string) Storage::disk('dokumente')->get(substr($sha, 0, 2).'/'.substr($sha, 2, 2).'/'.$sha);
    }

    #[Test]
    public function ohne_geklaerten_steuerstatus_keine_rechnung(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Status');
        $this->rechnung();
    }

    #[Test]
    public function regelbesteuert_rechnet_die_umsatzsteuer_und_legt_die_forderung_an(): void
    {
        $this->steuerstatus('regelbesteuert');
        $r = (array) DB::table('rechnung')->where('id', $this->rechnung('33.33', '3'))->first();
        $this->assertSame(['R-2027-0001', '99.99', '19.00', '118.99', '2027-03-15'], [$r['nummer'], $r['netto'], $r['steuer'], $r['brutto'], $r['faellig_am']]);
        $this->assertSame('118.99', app(Mitgliedskonto::class)->fuerPartner($this->firma, '2027-03-01')['saldo']);

        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-03-10', '118.99', ['verwendungszweck' => 'R-2027-0001']);
        $this->assertSame((int) $r['forderung_id'], app(Zahlungseingaenge::class)->vorschlaege($umsatz)[0]['forderung_id'] ?? null);

        // Die Rechnungsliste kennt die Zahlung (Verknüpfungen V10, 6.12.2026)
        $this->assertNull(app(Rechnungen::class)->liste()[0]->bezahlt_am);
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Leistungen (Test)', Richtung::Einnahme, Sphaere::Zweckbetrieb);
        $buchung = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-10', 'Rechnung R-2027-0001', [$umsatz], [new Buchungszeile('118.99', $kategorie, Sphaere::Zweckbetrieb)]);
        app(Zahlungseingaenge::class)->zuordnen((int) auth()->id(), $umsatz, (int) $r['forderung_id'], '118.99');
        $zeile = app(Rechnungen::class)->liste()[0];
        $this->assertSame(['2027-03-10', $umsatz, $buchung], [$zeile->bezahlt_am, (int) $zeile->zahlung_umsatz_id, (int) $zeile->zahlung_buchung_id]);
    }

    #[Test]
    public function kleinunternehmer_ohne_steuer_mit_hinweis(): void
    {
        $this->steuerstatus('kleinunternehmer');
        $id = $this->rechnung();
        $this->assertSame('0.00', DB::table('rechnung')->where('id', $id)->value('steuer'));
        $xml = $this->xml($id);
        $this->assertStringContainsString('§ 19 UStG', $xml);
        $this->assertStringContainsString('Bäckerei Muster &amp; Söhne', $xml);
        $this->assertStringContainsString('<ram:CategoryCode>E</ram:CategoryCode>', $xml);
        $this->assertStringContainsString('urn:cen.eu:en16931:2017<', $xml);
    }

    #[Test]
    public function mit_leitweg_id_eine_xrechnung(): void
    {
        $this->steuerstatus('regelbesteuert');
        $id = $this->rechnungen->stellen($this->firma, '2027-02-01', '2027-02-01', [['leistungsart' => $this->anzeige, 'text' => 'Stand', 'menge' => '1', 'einzelpreis' => '50.00']], '08222000-1234-56');
        $xml = $this->xml($id);
        $this->assertStringContainsString('xrechnung_3.0', $xml);
        $this->assertStringContainsString('<ram:BuyerReference>08222000-1234-56</ram:BuyerReference>', $xml);
        $this->assertStringContainsString('<ram:GrandTotalAmount>59.50</ram:GrandTotalAmount>', $xml);
    }

    #[Test]
    public function storno_hebt_auf_und_die_nummern_bleiben_lueckenlos(): void
    {
        $this->steuerstatus('regelbesteuert');
        $id = $this->rechnung();
        $storno = $this->rechnungen->stornieren($id, 'Falscher Preis');
        $this->assertSame(['R-2027-0002', '-119.00'], array_values((array) DB::table('rechnung')->where('id', $storno)->first(['nummer', 'brutto'])));
        $this->assertSame('0.00', app(Mitgliedskonto::class)->fuerPartner($this->firma, '2027-03-01')['saldo']);
        $this->assertStringContainsString('<ram:TypeCode>384</ram:TypeCode>', $this->xml($storno));
        $this->assertSame('R-2027-0003', DB::table('rechnung')->where('id', $this->rechnung())->value('nummer'));

        $this->expectException(\DomainException::class);
        $this->rechnungen->stornieren($id, 'noch einmal');
    }

    #[Test]
    public function die_datenbank_laesst_keine_luecke_und_keine_aenderung(): void
    {
        $this->steuerstatus('regelbesteuert');
        $id = $this->rechnung();
        $zeile = (array) DB::table('rechnung')->where('id', $id)->first();
        unset($zeile['id']);
        foreach ([
            fn () => DB::table('rechnung')->insert(['lfd' => 5, 'nummer' => 'X'] + $zeile),
            fn () => DB::table('rechnung')->where('id', $id)->update(['netto' => '1.00']),
        ] as $versuch) {
            try {
                DB::transaction(fn () => $versuch());
                $this->fail('hätte scheitern müssen');
            } catch (QueryException) {
            }
        }
        $this->assertSame(1, DB::table('rechnung')->count());
    }

    #[Test]
    public function rechnungslauf_stellt_jede_vereinbarung_einmal(): void
    {
        $this->steuerstatus('regelbesteuert');
        $v = app(Leistungsvereinbarungen::class)->vereinbaren($this->firma, $this->anzeige, '2027-01-01', '500.00', 'Sponsoring 2027');
        $this->assertCount(1, $this->rechnungen->laufvorschau('2027'));
        $this->assertSame(1, $this->rechnungen->lauf('2027', [$v]));
        $this->assertSame([], $this->rechnungen->laufvorschau('2027'));
        $this->rechnungen->stornieren((int) DB::table('rechnung')->value('id'), 'Irrtum');
        $this->assertCount(1, $this->rechnungen->laufvorschau('2027'), 'Nach dem Storno wieder fällig');
    }

    #[Test]
    public function girocode_und_masken(): void
    {
        $this->assertSame("BCD\n002\n1\nSCT\n\nVerein\nDE89370400440532013000\nEUR118.99\n\n\nR-2027-0001", Girocodeerzeugung::inhalt('Verein', 'DE89370400440532013000', '118.99', 'R-2027-0001'));
        $this->steuerstatus('regelbesteuert');
        $this->rechnung();
        Livewire::test(Rechnungsliste::class)->assertOk()->assertSee('Bäckerei Muster');
        // PDF und XML öffnen im Fundus-Betrachter über der Liste; die XML lesbar (4.12.2026, B3/B4)
        $id = (int) DB::table('rechnung')->value('id');
        Livewire::test(Rechnungsliste::class)->callTableAction('xml', (string) $id)
            ->assertMountedActionModalSee(['ZUGFeRD / Factur-X CII', 'R-2027-0001', 'Anzeige Festschrift', '119,00']);
        // Versand für Markierte (8.12.2026): ohne Vorlage „Rechnung“ übersprungen, mit Grund
        Livewire::test(Rechnungsliste::class)->selectTableRecords([(string) $id])
            ->callAction(TestAction::make('alleVersenden')->table()->bulk())->assertNotified('Nichts in den Ausgang gelegt');
        $this->assertSame(0, DB::table('nachricht')->count());
        Livewire::test(Leistungsvereinbarungsliste::class)->assertOk();
        Livewire::test(Leistungsartenliste::class)->assertOk()->assertSee('Anzeige');
    }
}

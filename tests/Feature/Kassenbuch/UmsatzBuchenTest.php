<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\Kassenbuch\Kassenbuchformular;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Kassenbuch\Belege;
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
use App\Models\Buchung;
use App\Models\Kontoumsatz;
use App\Projekte\Projekte;
use App\Zugang\Recht;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Dialog „Umsatz buchen“ (23.11.2026): Datum fest auf dem Umsatztag, Betrag vorbelegt, Restzeile mit dem
 * noch nicht verteilten Betrag, Belege mit allen Angaben statt nur der Nummer.
 */
final class UmsatzBuchenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $giro;

    private int $beitrag;

    private int $porto;

    private \Closure $repeaterZurueck;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->repeaterZurueck = Repeater::fake();

        app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorien = app(Buchungskategorien::class);
        $this->beitrag = $kategorien->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
        $this->porto = $kategorien->mitSphaere('2027-01-01', 'Testporto', Richtung::Beides, Sphaere::Ideell);

        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->actingAs($user);
    }

    protected function tearDown(): void
    {
        ($this->repeaterZurueck)();
        parent::tearDown();
    }

    private function umsatz(string $betrag = '24.00'): Kontoumsatz
    {
        return Kontoumsatz::liste()->findOrFail(app(Kontoumsaetze::class)->erfassen($this->giro, '2027-02-01', $betrag, ['verwendungszweck' => 'Testzweck']));
    }

    /** @return list<array<string, mixed>> */
    private static function zeilen(mixed $komponente): array
    {
        return array_values(self::zeilenMitSchluessel($komponente));
    }

    /** @return array<string|int, array<string, mixed>> Zeilen des Dialogs, wie der Repeater sie hält */
    private static function zeilenMitSchluessel(mixed $komponente): array
    {
        return $komponente->instance()->mountedActions[0]['data']['zeilen'];
    }

    #[Test]
    public function betrag_ist_auch_ohne_kategorie_vorbelegt_und_das_datum_ist_der_umsatztag(): void
    {
        $umsatz = $this->umsatz();

        $test = Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($umsatz))
            ->assertSchemaStateSet(['buchungsdatum' => '2027-02-01', 'summe' => '24.00']);
        $zeilen = self::zeilen($test);
        $this->assertCount(1, $zeilen);
        $this->assertSame('24,00', $zeilen[0]['betrag']);
        $this->assertNull($zeilen[0]['kategorie']);

        // Auch wenn jemand ein anderes Datum schickt: gebucht wird am Tag des Umsatzes
        $test->fillForm(['buchungsdatum' => '2027-03-15', 'zeilen' => [['betrag' => '24,00', 'kategorie' => $this->beitrag, 'sphaere' => 'ideell']]])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Gebucht');
        $this->assertSame('2027-02-01', DB::table('buchung')->value('buchungsdatum'));
    }

    #[Test]
    public function buchen_und_naechster_bucht_und_oeffnet_den_naechsten_offenen_umsatz_der_liste(): void
    {
        $kontoumsaetze = app(Kontoumsaetze::class);
        // Die Liste steht neueste zuerst: 03.02., 02.02. (schon gebucht), 01.02.
        $aelter = $kontoumsaetze->erfassen($this->giro, '2027-02-01', '5.00');
        $gebucht = $kontoumsaetze->erfassen($this->giro, '2027-02-02', '6.00');
        app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-02', 'Beitrag', [$gebucht],
            [new Buchungszeile('6.00', $this->beitrag, Sphaere::Ideell)]);
        $neuer = Kontoumsatz::liste()->findOrFail($kontoumsaetze->erfassen($this->giro, '2027-02-03', '7.00'));

        Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($neuer))
            ->fillForm(['buchungstext' => 'Test', 'zeilen' => [['betrag' => '7,00', 'kategorie' => $this->beitrag, 'sphaere' => 'ideell']]])
            ->callMountedAction(['weiter' => true])
            ->assertHasNoFormErrors()
            ->assertNotified('Gebucht')
            ->assertActionMounted(TestAction::make('buchen')->table(Kontoumsatz::liste()->findOrFail($aelter)))
            // Der letzte offene: danach bleibt kein Dialog offen, sondern ein Hinweis
            ->fillForm(['buchungstext' => 'Test', 'zeilen' => [['betrag' => '5,00', 'kategorie' => $this->beitrag, 'sphaere' => 'ideell']]])
            ->callMountedAction(['weiter' => true])
            ->assertNotified('Kein weiterer offener Umsatz in dieser Liste');

        $this->assertSame(3, DB::table('buchung_kontoumsatz_gueltig')->count());
    }

    #[Test]
    public function ein_kleinerer_betrag_legt_eine_restzeile_an_und_ihre_kategorie_verteilt_den_rest(): void
    {
        $test = Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($this->umsatz()))
            ->set('mountedActions.0.data.zeilen.0.betrag', '20,00');

        $zeilen = self::zeilen($test);
        $this->assertCount(2, $zeilen);
        $this->assertTrue($zeilen[1]['rest']);
        $this->assertSame('4,00', $zeilen[1]['betrag']);

        // Ein anderer Betrag in der ersten Zeile führt dieselbe Restzeile nach
        $test->set('mountedActions.0.data.zeilen.0.betrag', '21,50');
        $zeilen = self::zeilen($test);
        $this->assertCount(2, $zeilen);
        $this->assertSame('2,50', $zeilen[1]['betrag']);

        // Ohne Kategorie lässt sich die Restzeile nicht speichern
        $test->set('mountedActions.0.data.zeilen.0.kategorie', $this->beitrag)
            ->set('mountedActions.0.data.zeilen.0.sphaere', 'ideell')
            ->callMountedAction()
            ->assertHasFormErrors();
        $this->assertSame(0, DB::table('buchung')->count());

        // Kategorie in der Restzeile: Sie wird eine normale Zeile, eine neue Restzeile gibt es nicht
        $schluessel = array_keys(self::zeilenMitSchluessel($test))[1];
        $test->set("mountedActions.0.data.zeilen.{$schluessel}.kategorie", $this->porto);
        $zeilen = self::zeilen($test);
        $this->assertCount(2, $zeilen);
        $this->assertFalse($zeilen[1]['rest']);
        $this->assertSame('ideell', $zeilen[1]['sphaere']);

        $test->callMountedAction()->assertHasNoFormErrors()->assertNotified('Gebucht');
        $this->assertSame(['2.50', '21.50'], DB::table('buchung_zeile')->orderBy('betrag')->pluck('betrag')->all());
    }

    #[Test]
    public function stimmt_die_summe_wieder_verschwindet_die_restzeile(): void
    {
        $test = Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($this->umsatz()))
            ->set('mountedActions.0.data.zeilen.0.betrag', '20,00')
            ->set('mountedActions.0.data.zeilen.0.betrag', '24,00');

        $this->assertCount(1, self::zeilen($test));
    }

    #[Test]
    public function eine_leere_restzeile_wird_nicht_gespeichert(): void
    {
        // Rechnet der Browser den Rest auf 0, steht in der Restzeile kein Betrag mehr. Kommt das Speichern
        // vor dem Abgleich auf dem Server an, wird sie übergangen.
        $zeilen = Kassenbuchformular::ausFormular([
            ['rest' => false, 'betrag' => '24,00', 'kategorie' => $this->beitrag, 'sphaere' => 'ideell'],
            ['rest' => true, 'betrag' => '', 'kategorie' => null, 'sphaere' => null],
        ]);

        $this->assertCount(1, $zeilen);
        $this->assertSame('24.00', $zeilen[0]->betrag);
    }

    #[Test]
    public function zeilen_aendern_hat_dieselbe_restzeile(): void
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-02-01', '24.00');
        $id = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-01', 'Beitrag', [$umsatz],
            [new Buchungszeile('24.00', $this->beitrag, Sphaere::Ideell)]);

        $test = Livewire::test(Buchungsliste::class)
            ->mountAction(TestAction::make('zeilen')->table(Buchung::liste()->findOrFail($id)))
            ->set('mountedActions.0.data.zeilen.0.betrag', '30,00');

        $zeilen = self::zeilen($test);
        $this->assertCount(2, $zeilen);
        $this->assertSame('-6,00', $zeilen[1]['betrag']);
    }

    #[Test]
    public function belege_zeigen_art_aussteller_datum_betrag_und_rechnungsnummer(): void
    {
        $jahr = (int) DB::table('geschaeftsjahr')->value('id');
        $beleg = app(Belege::class)->anlegen($jahr, 'rechnung', '2027-01-28', aussteller: 'Testdruckerei', betrag: '-1234.50', ablageort: 'Ordner 2027', rechnungsnummer: 'R-17');

        $text = Buchungsliste::belegsuche('', nur: [$beleg])[$beleg];
        $this->assertStringContainsString(' · Rechnung · Testdruckerei · 28.01.2027 · -1.234,50 € · Rechnung R-17', $text);

        // Im Tooltip der Buchungsliste dieselbe Beschriftung
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-02-01', '-1234.50');
        $id = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-01', 'Druck', [$umsatz],
            [new Buchungszeile('-1234.50', $this->porto, Sphaere::Ideell)]);
        app(Belege::class)->verknuepfen($beleg, $id);
        $this->assertSame($text, Buchung::liste()->findOrFail($id)->beleg_anzeige);
    }

    #[Test]
    public function beim_buchen_legt_das_plus_am_projektfeld_ein_neues_projekt_an(): void
    {
        // Wunsch 24.11.2026: fehlendes Projekt (z. B. zweckgebundene Spende) direkt im Dialog anlegen
        $test = Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($this->umsatz()))
            ->mountAction(TestAction::make('createOption')->schemaComponent('zeilen.0.projekt'))
            // Laufzeit ab = Umsatztag, Art = Spendenaktion vorbelegt
            ->assertSet('mountedActions.1.data.ab', '2027-02-01')
            ->assertSet('mountedActions.1.data.art', 'spendenaktion')
            ->set('mountedActions.1.data.bezeichnung', 'Spenden Schulgarten')
            ->callMountedAction()
            ->assertHasNoFormErrors();

        $id = (int) DB::table('projekt_zustand')->where('bezeichnung', 'Spenden Schulgarten')->value('projekt_id');
        $this->assertGreaterThan(0, $id);
        $this->assertSame(['2027-02-01', null], app(Projekte::class)->laufzeit($id));
        $this->assertSame($id, (int) self::zeilen($test)[0]['projekt']);

        $test->set('mountedActions.0.data.zeilen.0.kategorie', $this->beitrag)
            ->set('mountedActions.0.data.zeilen.0.sphaere', 'ideell')
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Gebucht');
        $this->assertSame($id, (int) DB::table('buchung_zeile')->value('projekt_id'));
    }

    #[Test]
    public function ohne_recht_ist_das_plus_am_projektfeld_ausgegraut(): void
    {
        $umsatz = $this->umsatz();
        // Die Rollen, die buchen, dürfen auch Projekte anlegen; das fehlende Recht darum hier nur nachgestellt
        Gate::define(Recht::ProjektePflegen->value, fn (): bool => false);

        Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($umsatz))
            ->assertActionDisabled(TestAction::make('createOption')->schemaComponent('zeilen.0.projekt'));
        $this->assertSame(0, DB::table('projekt')->count());
    }
}

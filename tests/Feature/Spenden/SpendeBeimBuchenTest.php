<?php

declare(strict_types=1);

namespace Tests\Feature\Spenden;

use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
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
use App\Partner\Partnerverwaltung;
use App\Spenden\Spenden;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Geldspende gleich beim Buchen erfassen und „Spende erfassen“ im Fenster der Buchung (28.11.2026, Fachkonzept 9.1, 10.7).
 * Spendenkategorien nennt der Vereinsparameter „spenden.kategorien“ (Vorgabe „Spenden“).
 */
final class SpendeBeimBuchenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string IBAN = 'DE89370400440532013000';

    private int $giro;

    private int $spenden;

    private int $verkauf;

    private int $ida;

    private \Closure $repeaterZurueck;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-02-10 10:00');
        Filament::setCurrentPanel('verwaltung');
        $this->repeaterZurueck = Repeater::fake();
        app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorien = app(Buchungskategorien::class);
        $this->spenden = $kategorien->mitSphaere('2027-01-01', 'Spenden', Richtung::Einnahme, Sphaere::Ideell);
        $this->verkauf = $kategorien->mitSphaere('2027-01-01', 'Testverkauf', Richtung::Einnahme, Sphaere::Zweckbetrieb);
        $this->ida = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Spende']);
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);
    }

    protected function tearDown(): void
    {
        ($this->repeaterZurueck)();
        parent::tearDown();
    }

    private function umsatz(string $tag, string $betrag, ?string $iban = self::IBAN): Kontoumsatz
    {
        return Kontoumsatz::liste()->findOrFail(app(Kontoumsaetze::class)->erfassen($this->giro, $tag, $betrag,
            ['gegenpartei_name' => 'IDA SPENDE', 'gegenpartei_iban' => $iban, 'verwendungszweck' => 'Spende']));
    }

    private function gebucht(Kontoumsatz $umsatz, int $kategorie): int
    {
        return app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, $umsatz->buchungstag, 'Spende', [$umsatz->id],
            [new Buchungszeile($umsatz->betrag, $kategorie, Sphaere::Ideell)]);
    }

    #[Test]
    public function mit_spendenkategorie_entsteht_die_spende_mit_der_buchung_und_der_spender_ist_vorbelegt(): void
    {
        // Frühere Spende von derselben IBAN: Ida
        $frueher = $this->umsatz('2027-01-05', '20.00');
        $buchung = $this->gebucht($frueher, $this->spenden);
        app(Spenden::class)->ausBuchung((int) DB::table('buchung_zeile')->where('buchung_id', $buchung)->value('id'), $this->ida);

        $neu = $this->umsatz('2027-02-01', '50.00');
        $this->assertSame($this->ida, app(Spenden::class)->spenderVorschlag($neu->id));

        Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($neu))
            ->assertSchemaStateSet(['spende_partner' => $this->ida, 'vorschlag' => $this->spenden])
            ->assertMountedActionModalSee('Als Geldspende erfassen')
            ->callMountedAction()->assertHasNoFormErrors()->assertNotified('Gebucht');

        $spende = DB::table('spende')->orderByDesc('id')->first();
        $this->assertNotNull($spende);
        $this->assertSame([$this->ida, '50.00', '2027-02-01'], [(int) $spende->partner_id, (string) $spende->betrag, (string) $spende->datum]);
        $this->assertSame(2, DB::table('spende')->count());
    }

    #[Test]
    public function ohne_spendenkategorie_oder_abgewaehlt_entsteht_keine_spende(): void
    {
        $verkauf = $this->umsatz('2027-02-01', '30.00', null);
        Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($verkauf))
            ->fillForm(['zeilen' => [['betrag' => '30,00', 'kategorie' => $this->verkauf, 'sphaere' => 'zweckbetrieb']]])
            ->assertMountedActionModalDontSee('Als Geldspende erfassen')
            ->callMountedAction()->assertHasNoFormErrors();

        $abgewaehlt = $this->umsatz('2027-02-02', '40.00', null);
        Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($abgewaehlt))
            ->fillForm(['zeilen' => [['betrag' => '40,00', 'kategorie' => $this->spenden, 'sphaere' => 'ideell']], 'spende_erfassen' => false])
            ->callMountedAction()->assertHasNoFormErrors();

        $this->assertSame(2, DB::table('buchung_kontoumsatz_gueltig')->count());
        $this->assertSame(0, DB::table('spende')->count());
    }

    #[Test]
    public function im_fenster_der_buchung_spende_erfassen_solange_es_keine_gibt(): void
    {
        $umsatz = $this->umsatz('2027-02-01', '50.00');
        $buchung = Buchung::liste()->findOrFail($this->gebucht($umsatz, $this->spenden));

        Livewire::test(Buchungsliste::class)
            ->mountAction(TestAction::make('ansehen')->table($buchung))
            ->assertMountedActionModalSee('Spende erfassen')
            ->mountAction(TestAction::make('spendeErfassen')->arguments(['umsatz' => $umsatz->id]))
            ->setActionData(['partner' => $this->ida])
            ->callMountedAction()
            ->assertNotified('Spende erfasst');

        $this->assertSame($this->ida, (int) DB::table('spende')->value('partner_id'));
        $this->assertSame([], app(Spenden::class)->offeneZeilen($buchung->id));
        Livewire::test(Buchungsliste::class)
            ->mountAction(TestAction::make('ansehen')->table($buchung))
            ->assertMountedActionModalDontSee('Spende erfassen');
    }
}

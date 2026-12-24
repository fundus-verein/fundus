<?php

declare(strict_types=1);

namespace Tests\Feature\Ruecklagen;

use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Kassenbuch\Ruecklagenliste;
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
use App\Models\Ruecklage;
use App\Ruecklagen\Bewegungsart;
use App\Ruecklagen\Ruecklagen;
use App\Ruecklagen\Ruecklagenart;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Kassenbuch › Rücklagen (Fachkonzept 10.9). Alle Daten sind erfunden. */
final class RuecklagenOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $beschluss;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->travelTo('2027-12-31 10:00:00');
        $this->anmelden(Rolle::Kasse);
        app(Geschaeftsjahre::class)->anlegen(2027);
        $gremium = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Testvorstand', 'TV');
        $this->beschluss = app(Beschluesse::class)->erfassen($gremium, '2027-12-01', 'sitzung', 'Rücklagen 2027', 'Der Vorstand beschließt die Rücklagen.');

        // Spenden 3.000 € → Höchstbetrag freie Rücklage 300 €
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testspende', Richtung::Einnahme, Sphaere::Ideell);
        app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-01', 'Spenden', [
            app(Kontoumsaetze::class)->erfassen($giro, '2027-03-01', '3000.00', ['verwendungszweck' => 'SPENDEN']),
        ], [new Buchungszeile('3000.00', $kategorie, Sphaere::Ideell)]);
    }

    #[Test]
    public function kasse_legt_an_und_bildet_mit_empfehlung(): void
    {
        Livewire::test(Ruecklagenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'art' => Ruecklagenart::Zweck->value, 'ab' => '2027-12-31', 'bezeichnung' => 'Spielgeräte Pausenhof',
                'zweck' => 'Neue Spielgeräte', 'verwendung_bis' => '2029-06-30', 'beschluss_id' => $this->beschluss, 'betrag' => '1.000,00',
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Angelegt')
            ->assertSee('Spielgeräte Pausenhof')
            ->assertSee('1.000,00 €');

        Livewire::test(Ruecklagenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'art' => Ruecklagenart::Frei->value, 'ab' => '2027-01-01', 'bezeichnung' => 'Freie Rücklage', 'zweck' => 'Sicherung der Vereinsarbeit',
            ])
            ->assertHasNoFormErrors();
        $frei = Ruecklage::uebersicht('2027-12-31')->where('bezeichnung', 'Freie Rücklage')->firstOrFail();

        // Empfehlung: Höchstbetrag 10 % von 3.000 €
        Livewire::test(Ruecklagenliste::class)
            ->mountAction(TestAction::make('bilden')->table($frei))
            ->assertSchemaStateSet(['betrag' => '300,00', 'stichtag' => '2027-12-31'])
            ->setActionData(['beschluss_id' => $this->beschluss, 'betrag' => '500,00'])
            ->callMountedAction()
            ->assertNotified('Gebildet, bitte prüfen');
        $this->assertSame('500.00', app(Ruecklagen::class)->stand($frei->id, '2027-12-31'));
    }

    #[Test]
    public function aufgeloeste_ruecklagen_ohne_bestand_sind_ausgeblendet(): void
    {
        $dienst = app(Ruecklagen::class);
        $leer = $dienst->anlegen(Ruecklagenart::Frei, 'Alte Rücklage', 'Sicherung', '2027-01-01');
        $dienst->bilden($leer, '2027-03-31', '100', $this->beschluss);
        $dienst->aufloesen($leer, Bewegungsart::AufloesungWegfall, '2027-06-30', '100', $this->beschluss);
        $dienst->anlegen(Ruecklagenart::Frei, 'Neue Rücklage', 'Sicherung', '2027-01-01');
        $voll = $dienst->anlegen(Ruecklagenart::Frei, 'Volle Rücklage', 'Sicherung', '2027-01-01');
        $dienst->bilden($voll, '2027-03-31', '50', $this->beschluss);

        // Standard: aufgelöste mit 0 € weg, neue ohne Bewegung und solche mit Bestand bleiben
        Livewire::test(Ruecklagenliste::class)
            ->assertDontSee('Alte Rücklage')
            ->assertSee('Neue Rücklage')
            ->assertSee('Volle Rücklage')
            ->filterTable('zeigen', 'alle')
            ->assertSee('Alte Rücklage');
    }

    #[Test]
    public function vorstand_sieht_nur_und_schalter_blendet_aus(): void
    {
        $id = app(Ruecklagen::class)->anlegen(Ruecklagenart::Zweck, 'Schulgarten', 'Hochbeete', '2027-01-01', verwendungBis: '2027-06-30');
        app(Ruecklagen::class)->bilden($id, '2027-03-31', '200', $this->beschluss);
        $listen = array_column(Arbeitslisten::fuer((int) Auth::id()), 'anzahl', 'titel');
        $this->assertSame(1, $listen['Zweckrücklagen überfällig']);

        $this->anmelden(Rolle::Vorstand);
        $record = Ruecklage::uebersicht('2027-12-31')->findOrFail($id);
        Livewire::test(Ruecklagenliste::class)
            ->assertSee('Schulgarten')
            ->assertActionDisabled(TestAction::make('anlegen')->table())
            ->assertActionDisabled(TestAction::make('aufloesen')->table($record))
            ->mountAction(TestAction::make('bewegungen')->table($record))
            ->assertMountedActionModalSee('Bildung');

        app(Vereinsparameter::class)->festlegen('kassenbuch.ruecklagen_aktiv', '2027-01-01', false);
        $this->get(Ruecklagenliste::getUrl())->assertForbidden();
        $this->assertSame(1, DB::table('ruecklage')->where('id', $id)->count());
    }
}

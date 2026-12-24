<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Kassenbuch\Belegabgleich;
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
 * „Gemeinsam buchen“ in der Kontoumsatzliste (24.11.2026, Fachkonzept 10.7): Eine Zahlung, die wegen eines
 * Überweisungslimits in mehreren Überweisungen rausging, wird eine Buchung mit allen Umsätzen und einem Beleg.
 */
final class GemeinsamBuchenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $giro;

    private int $foerderung;

    private int $jahr;

    private \Closure $repeaterZurueck;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->repeaterZurueck = Repeater::fake();

        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->foerderung = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testförderung', Richtung::Beides, Sphaere::Ideell);

        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->actingAs($user);
    }

    protected function tearDown(): void
    {
        ($this->repeaterZurueck)();
        parent::tearDown();
    }

    private function umsatz(string $tag, string $betrag): int
    {
        return app(Kontoumsaetze::class)->erfassen($this->giro, $tag, $betrag, [
            'gegenpartei_name' => 'Teststiftung', 'verwendungszweck' => 'Testprojekt Förderung',
        ]);
    }

    private function rechnung(string $betrag): int
    {
        return app(Belege::class)->anlegen($this->jahr, 'rechnung', '2027-03-20', aussteller: 'Teststiftung', betrag: $betrag, ablageort: 'Ordner 2027');
    }

    #[Test]
    public function zwei_teilueberweisungen_werden_eine_buchung_mit_summe_letztem_tag_und_beleg(): void
    {
        $erste = $this->umsatz('2027-03-23', '-1500.00');
        $zweite = $this->umsatz('2027-03-24', '-2000.00');
        $rechnung = $this->rechnung('-3500.00');

        $test = Livewire::test(Kontoumsatzliste::class)
            ->selectTableRecords([$zweite, $erste])
            ->mountAction(TestAction::make('gemeinsam')->table()->bulk())
            // Summe beider Umsätze, Tag des letzten, die Rechnung über die Summe ist vorgeschlagen
            ->assertSchemaStateSet(['buchungsdatum' => '2027-03-24', 'summe' => '-3500.00', 'beleg_ids' => [$rechnung]]);
        $zeilen = array_values($test->get('mountedActions.0.data.zeilen'));
        $this->assertCount(1, $zeilen);
        $this->assertSame('-3.500,00', $zeilen[0]['betrag']);

        $test->fillForm(['zeilen' => [['betrag' => '-3500,00', 'kategorie' => $this->foerderung, 'sphaere' => 'ideell']]])
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('Gebucht');

        $buchung = DB::table('buchung')->sole();
        $this->assertSame('2027-03-24', $buchung->buchungsdatum);
        $this->assertSame(Buchungsart::EinnahmeAusgabe->value, $buchung->buchungsart);
        $this->assertEqualsCanonicalizing([$erste, $zweite], DB::table('buchung_kontoumsatz')->where('buchung_id', $buchung->id)->pluck('kontoumsatz_id')->all());
        $this->assertSame([$rechnung], DB::table('belegverknuepfung')->where('buchung_id', $buchung->id)->pluck('beleg_id')->all());
        $this->assertSame([], app(Kontoumsaetze::class)->klaerungsliste());
    }

    #[Test]
    public function einnahme_und_ausgabe_zusammen_lehnt_der_knopf_vor_dem_dialog_ab(): void
    {
        $rein = $this->umsatz('2027-03-23', '100.00');
        $raus = $this->umsatz('2027-03-23', '-40.00');

        Livewire::test(Kontoumsatzliste::class)
            ->selectTableRecords([$rein, $raus])
            ->mountAction(TestAction::make('gemeinsam')->table()->bulk())
            ->assertActionNotMounted(TestAction::make('gemeinsam')->table()->bulk())
            ->assertNotified('Nicht möglich');

        $this->assertSame(0, DB::table('buchung')->count());
    }

    #[Test]
    public function beleg_zuordnen_findet_zu_gemeinsam_gebuchten_umsaetzen_die_rechnung_ueber_die_summe(): void
    {
        $erste = $this->umsatz('2027-03-23', '-1500.00');
        $zweite = $this->umsatz('2027-03-24', '-2000.00');
        $rechnung = $this->rechnung('-3500.00');
        $id = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-24', 'Förderung', [$erste, $zweite],
            [new Buchungszeile('-3500.00', $this->foerderung, Sphaere::Ideell)]);

        $this->assertSame([$rechnung], array_column(app(Belegabgleich::class)->belegeZurBuchung($id), 'id'));
    }
}

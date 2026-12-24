<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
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
use App\Models\Beleg;
use App\Models\Buchung;
use App\Models\Kontoumsatz;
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

/**
 * Eigenbeleg ohne Betrag (Ausgleich auf 0, Fachkonzept 10.6) und die Vorgabe „zu erledigen“ in
 * Kontoumsätze, Kassenbuch und Belege (24.11.2026).
 */
final class ZuErledigenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $jahr;

    private int $giro;

    private int $beitrag;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        Storage::fake('local');

        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->beitrag = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
    }

    private function anmelden(Rolle $rolle, string $name): void
    {
        $user = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);
    }

    /** @return array{0: int, 1: int} Umsatz und Buchung */
    private function buchung(string $betrag = '30.00'): array
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-03-01', $betrag);

        return [$umsatz, app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-01', 'Testbeitrag', [$umsatz], [
            new Buchungszeile($betrag, $this->beitrag, Sphaere::Ideell),
        ])];
    }

    /** Fremdbeleg zur Buchung und festschreiben: danach ist nichts mehr zu tun */
    private function erledigt(int $buchung): int
    {
        $beleg = app(Belege::class)->anlegen($this->jahr, 'quittung', '2027-03-01', 'Testladen', '30.00', ablageort: 'Ordner 2027');
        app(Belege::class)->verknuepfen($beleg, $buchung);
        app(Buchungen::class)->festschreiben([$buchung]);

        return $beleg;
    }

    #[Test]
    public function falscher_umsatz_wird_mit_gegenumsatz_und_eigenbeleg_ohne_betrag_auf_null_ausgeglichen(): void
    {
        $this->anmelden(Rolle::Kasse, 'Testkasse');
        $umsaetze = app(Kontoumsaetze::class);
        $falsch = $umsaetze->erfassen($this->giro, '2027-03-01', '45.00');
        $gegen = $umsaetze->erfassen($this->giro, '2027-03-02', '-45.00');
        $buchung = app(Buchungen::class)->erfassen(Buchungsart::Geldtransfer, '2027-03-02', 'Ausgleich doppelt erfasster Umsatz', [$falsch, $gegen], []);

        // Über die Maske, Betragsfeld leer: kein Geldfluss
        Livewire::test(Belegliste::class)
            ->callAction(TestAction::make('eigenbeleg')->table(), [
                'geschaeftsjahr_id' => $this->jahr,
                'belegdatum' => '2027-03-02',
                'aussteller' => 'Testkasse',
                'betrag' => '',
                'begruendung' => 'Umsatz versehentlich doppelt erfasst, mit Gegenumsatz ausgeglichen',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Eigenbeleg angelegt');
        $beleg = (int) DB::table('beleg')->where('belegart', Belege::EIGENBELEG)->value('id');
        $this->assertNull(DB::table('beleg')->where('id', $beleg)->value('betrag'));
        app(Belege::class)->verknuepfen($beleg, $buchung);

        // Vier Augen wie bei jedem Eigenbeleg, dann lässt sich der Ausgleich festschreiben (I18, I63)
        $this->anmelden(Rolle::Vorsitz, 'Testvorsitz');
        app(Belege::class)->eigenbelegBestaetigen($beleg);
        // Festschreiben tut die Kasse (Recht „Kassenbuch buchen“, im Dienst geprüft, Audit B-06)
        $this->anmelden(Rolle::Kasse, 'Testkasse 2');
        app(Buchungen::class)->festschreiben([$buchung]);

        $this->assertSame('festgeschrieben', DB::table('buchung')->where('id', $buchung)->value('status'));
        $this->assertSame('0.00', $umsaetze->bestand($this->giro, '2027-03-31'));
    }

    #[Test]
    public function ein_beleg_ueber_null_euro_bleibt_verboten(): void
    {
        $this->anmelden(Rolle::Kasse, 'Testkasse');

        Livewire::test(Belegliste::class)
            ->callAction(TestAction::make('eigenbeleg')->table(), [
                'geschaeftsjahr_id' => $this->jahr,
                'belegdatum' => '2027-03-02',
                'aussteller' => 'Testkasse',
                'betrag' => '0,00',
                'begruendung' => 'Ausgleich',
            ])
            ->assertHasActionErrors(['betrag']);

        $this->expectException(QueryException::class);
        app(Belege::class)->eigenbelegAnlegen($this->jahr, '2027-03-02', 'Testkasse', '0.00', 'Ausgleich');
    }

    #[Test]
    public function kontoumsaetze_zeigen_beim_oeffnen_nur_umsaetze_ohne_buchung(): void
    {
        $this->anmelden(Rolle::Kasse, 'Testkasse');
        [$gebucht] = $this->buchung();
        $offen = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-03-05', '12.00');

        Livewire::test(Kontoumsatzliste::class)
            ->assertTableFilterExists('stand')
            ->assertCanSeeTableRecords(Kontoumsatz::liste()->whereKey($offen)->get())
            ->assertCanNotSeeTableRecords(Kontoumsatz::liste()->whereKey($gebucht)->get())
            // Das × am Chip zeigt alles
            ->removeTableFilter('stand')
            ->assertCanSeeTableRecords(Kontoumsatz::liste()->whereKey([$offen, $gebucht])->get());
    }

    #[Test]
    public function kassenbuch_zeigt_beim_oeffnen_nur_nicht_festgeschriebene_und_ansehen_findet_jede_buchung(): void
    {
        $this->anmelden(Rolle::Kasse, 'Testkasse');
        [, $fest] = $this->buchung();
        $this->erledigt($fest);
        [, $offen] = $this->buchung('12.00');

        Livewire::test(Buchungsliste::class)
            ->assertCanSeeTableRecords(Buchung::liste()->whereKey($offen)->get())
            ->assertCanNotSeeTableRecords(Buchung::liste()->whereKey($fest)->get())
            // Link „Buchung ansehen“ aus Belegen oder Berichten: auch eine festgeschriebene öffnet sich
            ->mountAction(TestAction::make('ansehen')->table($fest))
            ->assertActionMounted(TestAction::make('ansehen')->table($fest));

        // Ein Link mit eigenem Filter (Prüfpfad, Arbeitsliste) zeigt auch Festgeschriebenes
        Livewire::test(Buchungsliste::class, ['tableFilters' => ['geschaeftsjahr_id' => ['value' => $this->jahr]]])
            ->assertCanSeeTableRecords(Buchung::liste()->whereKey([$offen, $fest])->get());
    }

    #[Test]
    public function belege_zeigen_beim_oeffnen_nur_belege_ohne_buchung_oder_ohne_bestaetigung(): void
    {
        $this->anmelden(Rolle::Kasse, 'Testkasse');
        [, $fest] = $this->buchung();
        $erledigt = $this->erledigt($fest);
        $ohneBuchung = app(Belege::class)->anlegen($this->jahr, 'quittung', '2027-03-03', 'Testladen', '8.00', ablageort: 'Ordner 2027');
        $unbestaetigt = app(Belege::class)->eigenbelegAnlegen($this->jahr, '2027-03-04', 'Testkasse', '5.00', 'Quittung verloren');
        [, $offen] = $this->buchung('5.00');
        app(Belege::class)->verknuepfen($unbestaetigt, $offen);
        $storniert = app(Belege::class)->anlegen($this->jahr, 'quittung', '2027-03-05', 'Testladen', '9.00', ablageort: 'Ordner 2027');
        app(Belege::class)->stornieren($storniert, 'Irrtümlich angelegt');

        Livewire::test(Belegliste::class)
            ->assertCanSeeTableRecords(Beleg::liste()->whereKey([$ohneBuchung, $unbestaetigt])->get())
            ->assertCanNotSeeTableRecords(Beleg::liste()->whereKey([$erledigt, $storniert])->get())
            ->removeTableFilter('zustand')
            ->assertCanSeeTableRecords(Beleg::liste()->whereKey([$ohneBuchung, $unbestaetigt, $erledigt, $storniert])->get());
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Festschreibungsfrist;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Models\Buchung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** I50: Was nach Ablauf der Festschreibungsfrist noch erfasst ist, steht auf der Arbeitsliste */
final class FestschreibungsfristTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $jahr;

    private int $giro;

    private int $beitrag;

    protected function setUp(): void
    {
        parent::setUp();
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->beitrag = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
    }

    private function buchung(string $datum): int
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, $datum, '10.00');

        return app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, $datum, 'Beitrag', [$umsatz], [
            new Buchungszeile('10.00', $this->beitrag, Sphaere::Ideell),
        ]);
    }

    #[Test]
    public function vorgabe_ende_des_folgemonats(): void
    {
        $frist = app(Festschreibungsfrist::class);
        $this->assertSame('2027-02-28', $frist->ablauf('2027-01-15'));
        $this->assertSame('2027-02-28', $frist->ablauf('2027-01-31'));
        $this->assertSame('2028-01-31', $frist->ablauf('2027-12-01'));

        $januar = $this->buchung('2027-01-15');
        $februar = $this->buchung('2027-02-10');
        $this->assertSame([], $frist->ueberfaellig('2027-02-28'), 'Am letzten Tag der Frist ist noch nichts überfällig.');
        $this->assertSame([$januar], $frist->ueberfaellig('2027-03-01'));
        $this->assertSame([$januar, $februar], $frist->ueberfaellig('2027-04-01'));
    }

    #[Test]
    public function mit_frist_null_monate_gilt_das_ende_des_buchungsmonats(): void
    {
        app(Vereinsparameter::class)->festlegen('kassenbuch.festschreibungsfrist_monate', '2027-01-01', 0,
            kommentar: 'Test', heute: '2027-01-01');
        $this->assertSame('2027-01-31', app(Festschreibungsfrist::class)->ablauf('2027-01-15'));
    }

    #[Test]
    public function arbeitsliste_und_gefilterte_buchungsliste(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $alt = $this->buchung('2027-01-15');
        $neu = $this->buchung('2027-03-01');
        $this->travelTo('2027-03-10 10:00:00');

        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);

        $listen = array_column(Arbeitslisten::fuer($kasse->id), null, 'titel');
        $this->assertSame(1, $listen['Festschreibung überfällig']['anzahl']);
        $this->assertStringContainsString('ueberfaellig', urldecode($listen['Festschreibung überfällig']['url']));

        Livewire::withQueryParams(['tableFilters' => ['beleg' => ['value' => 'ueberfaellig']]])->test(Buchungsliste::class)
            ->assertCanSeeTableRecords([Buchung::liste()->findOrFail($alt)])
            ->assertCanNotSeeTableRecords([Buchung::liste()->findOrFail($neu)])
            ->assertTableColumnFormattedStateSet('status', 'erfasst, überfällig', Buchung::liste()->findOrFail($alt));
    }

    /**
     * Automatik (30.11.2026): Nur mit kassenbuch.festschreibung_automatisch schreibt der
     * Abendlauf am letzten Tag der Frist fest, ohne Person; was die Datenbank abweist, bleibt überfällig.
     */
    #[Test]
    public function automatik_schreibt_am_letzten_tag_der_frist_fest(): void
    {
        $januar = $this->buchung('2027-01-15');
        $belege = app(Belege::class);
        $belege->verknuepfen($belege->anlegen($this->jahr, 'quittung', '2027-01-15', 'Testladen', '10.00', ablageort: 'Ordner 2027'), $januar);
        $ohneBeleg = $this->buchung('2027-01-20');
        $februar = $this->buchung('2027-02-10');
        $status = fn (int $id): string => (string) Buchung::query()->whereKey($id)->value('status');

        // Vorgabe aus: nichts passiert, auch nicht nach der Frist
        $this->travelTo('2027-03-05 23:30:00');
        $befehl = $this->artisan('fundus:festschreiben-nach-frist');
        $this->assertInstanceOf(PendingCommand::class, $befehl);
        $befehl->expectsOutput('0 Buchung(en) festgeschrieben.')->assertSuccessful();
        $this->assertSame('erfasst', $status($januar));

        app(Vereinsparameter::class)->festlegen('kassenbuch.festschreibung_automatisch', '2027-01-01', true,
            grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2027-01-01');

        // Am letzten Tag der Frist des Januar (28.02.), der Februar hat noch Zeit
        $this->travelTo('2027-02-28 23:30:00');
        $ergebnis = app(Buchungen::class)->festschreibenNachFrist('2027-02-28');
        $this->assertSame(['festgeschrieben' => 1, 'abgewiesen' => [$ohneBeleg]], $ergebnis);
        $this->assertSame('festgeschrieben', $status($januar));
        $this->assertNull(Buchung::query()->whereKey($januar)->value('festgeschrieben_von'));
        $this->assertSame('erfasst', $status($februar));
        $this->assertSame([$ohneBeleg], app(Festschreibungsfrist::class)->ueberfaellig('2027-03-01'), 'Ohne Beleg bleibt sie überfällig (I18).');
    }
}

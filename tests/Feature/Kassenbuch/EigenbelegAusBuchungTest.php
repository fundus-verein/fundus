<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Buchungsliste;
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
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Eigenbeleg direkt aus der Buchung anlegen und zuordnen (Fachkonzept 10.6, 27.11.2026):
 * vorbelegt mit Datum, noch fehlendem Betrag, Gegenpartei und Buchungstext.
 */
final class EigenbelegAusBuchungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $jahr;

    private int $giro;

    private int $kategorie;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');

        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testausgabe', Richtung::Ausgabe, Sphaere::Ideell);
    }

    private function anmelden(Rolle $rolle, string $name = 'Testperson'): void
    {
        $user = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);
    }

    private function buchung(string $betrag = '-45.00'): int
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-03-04', $betrag, ['gegenpartei_name' => 'Testladen Muster']);

        return app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-04', 'Brezeln fürs Sommerfest', [$umsatz], [
            new Buchungszeile($betrag, $this->kategorie, Sphaere::Ideell),
        ]);
    }

    private function zeile(int $buchungId): Buchung
    {
        $buchung = Buchung::liste()->find($buchungId);
        $this->assertInstanceOf(Buchung::class, $buchung);

        return $buchung;
    }

    #[Test]
    public function vorbelegt_aus_der_buchung(): void
    {
        $this->anmelden(Rolle::Kasse);
        $buchung = $this->buchung();

        $this->assertSame([
            'belegdatum' => '2027-03-04',
            'betrag' => '-45,00',
            'aussteller' => 'Testladen Muster',
            'beschreibung' => 'Brezeln fürs Sommerfest',
        ], Buchungsliste::eigenbelegVorschlag($this->zeile($buchung)));
    }

    #[Test]
    public function vorbelegt_nur_den_noch_fehlenden_rest(): void
    {
        $this->anmelden(Rolle::Kasse);
        $buchung = $this->buchung();
        $belege = app(Belege::class);
        $belege->verknuepfen($belege->anlegen($this->jahr, 'quittung', '2027-03-04', 'Testladen Muster', '-30.00', ablageort: 'Ordner'), $buchung);

        $this->assertSame('-15,00', Buchungsliste::eigenbelegVorschlag($this->zeile($buchung))['betrag']);

        // Voll belegt: nichts mehr offen, das Feld bleibt leer
        $belege->verknuepfen($belege->anlegen($this->jahr, 'quittung', '2027-03-04', 'Testladen Muster', '-15.00', ablageort: 'Ordner'), $buchung);
        $this->assertNull(Buchungsliste::eigenbelegVorschlag($this->zeile($buchung))['betrag']);
    }

    #[Test]
    public function legt_an_und_ordnet_zu(): void
    {
        $this->anmelden(Rolle::Kasse);
        $buchung = $this->buchung();

        Livewire::test(Buchungsliste::class)
            ->mountAction(TestAction::make('eigenbeleg')->table($this->zeile($buchung)))
            ->assertSchemaStateSet(['betrag' => '-45,00', 'aussteller' => 'Testladen Muster', 'beschreibung' => 'Brezeln fürs Sommerfest'], 'mountedActionSchema0')
            ->setActionData(['begruendung' => 'Quittung beim Fest verloren'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Eigenbeleg angelegt und zugeordnet');

        $beleg = DB::table('beleg')->sole();
        $this->assertSame(
            ['eigenbeleg', '2027-03-04', '-45.00', 'Testladen Muster', 'Quittung beim Fest verloren', 'Brezeln fürs Sommerfest', $this->jahr],
            [$beleg->belegart, $beleg->belegdatum, $beleg->betrag, $beleg->aussteller, $beleg->eigenbeleg_begruendung, $beleg->beschreibung, $beleg->geschaeftsjahr_id],
        );
        $this->assertTrue(DB::table('belegverknuepfung')->where(['beleg_id' => $beleg->id, 'buchung_id' => $buchung])->exists());
        // Das Blatt zum Ausdrucken liegt gleich dabei
        $this->assertNotNull($beleg->dokument_id);
        // Mit Freigabe „Eigenbeleg“ wartet die Buchung auf die zweite Person (I63)
        $this->assertTrue($this->zeile($buchung)->beleg_fehlt);
    }

    #[Test]
    public function ohne_begruendung_nichts_angelegt(): void
    {
        $this->anmelden(Rolle::Kasse);
        $buchung = $this->buchung();

        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('eigenbeleg')->table($this->zeile($buchung)), ['begruendung' => ''])
            ->assertHasActionErrors(['begruendung']);

        $this->assertSame(0, DB::table('beleg')->count());
    }

    #[Test]
    public function nicht_an_festgeschriebener_buchung(): void
    {
        $this->anmelden(Rolle::Kasse);
        $buchung = $this->buchung();
        $belege = app(Belege::class);
        $belege->verknuepfen($belege->anlegen($this->jahr, 'kontoauszug', '2027-03-31', ablageort: 'Auszüge'), $buchung);
        app(Buchungen::class)->festschreiben([$buchung]);

        Livewire::test(Buchungsliste::class)
            ->assertActionHidden(TestAction::make('eigenbeleg')->table($this->zeile($buchung)));
    }

    #[Test]
    public function scheitert_die_zuordnung_gibt_es_keinen_eigenbeleg(): void
    {
        $this->anmelden(Rolle::Kasse);
        $buchung = $this->buchung();
        $belege = app(Belege::class);
        $belege->verknuepfen($belege->anlegen($this->jahr, 'kontoauszug', '2027-03-31', ablageort: 'Auszüge'), $buchung);
        app(Buchungen::class)->festschreiben([$buchung]);

        try {
            $belege->eigenbelegAnlegen($this->jahr, '2027-03-04', 'Testladen Muster', '-45.00', 'Quittung verloren', buchungId: $buchung + 999);
            $this->fail('Zuordnung zu einer fehlenden Buchung müsste scheitern.');
        } catch (\Throwable) {
            // erwartet
        }
        $this->assertSame(0, DB::table('beleg')->where('belegart', Belege::EIGENBELEG)->count());
    }
}

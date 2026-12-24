<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Belegliste;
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
use App\Models\Beleg;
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
 * Freitext „Informationen zum Beleg“ und die Belegsuche über alle Angaben (Fachkonzept 10.6, 23.11.2026).
 */
final class BelegInformationenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Belege $belege;

    private int $jahr;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        $this->belege = app(Belege::class);
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);
    }

    private function mitDatei(string $dateiname, ?string $beschreibung = null, string $aussteller = 'Bäckerei Krause', string $betrag = '84.50'): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'beleg');
        file_put_contents($pfad, "%PDF-1.4\n% Testrechnung\n%%EOF\n");
        try {
            return $this->belege->mitDateiAnlegen($this->jahr, 'rechnung', '2027-03-01', $pfad, $dateiname,
                aussteller: $aussteller, betrag: $betrag, rechnungsnummer: 'R-17', beschreibung: $beschreibung);
        } finally {
            unlink($pfad);
        }
    }

    private function beschreibung(int $beleg): ?string
    {
        return DB::table('beleg')->where('id', $beleg)->value('beschreibung');
    }

    #[Test]
    public function ohne_eingabe_gilt_der_dateiname_sonst_der_eingegebene_text(): void
    {
        $this->assertSame('Rechnung Sommerfest.pdf', $this->beschreibung($this->mitDatei('Rechnung Sommerfest.pdf')));
        $this->assertSame('Brötchen für das Sommerfest', $this->beschreibung($this->mitDatei('scan_001.pdf', '  Brötchen für das Sommerfest ')));
        $this->assertSame('scan_002.pdf', $this->beschreibung($this->mitDatei('scan_002.pdf', '   ')));

        // Papierbeleg ohne Datei: bleibt leer, die Datenbank nimmt keinen Text aus Leerzeichen
        $papier = $this->belege->anlegen($this->jahr, 'quittung', '2027-03-01', 'Testladen', '30.00', ablageort: 'Ordner 2027');
        $this->assertNull($this->beschreibung($papier));
        $this->expectException(QueryException::class);
        DB::table('beleg')->where('id', $papier)->update(['beschreibung' => ' ']);
    }

    #[Test]
    public function der_text_bleibt_auch_nach_dem_festschreiben_aenderbar_und_steht_im_protokoll(): void
    {
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testkauf', Richtung::Ausgabe, Sphaere::Ideell);
        $umsatz = app(Kontoumsaetze::class)->erfassen($giro, '2027-03-01', '-84.50');
        $buchung = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-01', 'Brötchen', [$umsatz], [
            new Buchungszeile('-84.50', $kategorie, Sphaere::Ideell),
        ]);
        $beleg = $this->mitDatei('rechnung.pdf');
        $this->belege->verknuepfen($beleg, $buchung);
        app(Buchungen::class)->festschreiben([$buchung]);

        // Entscheidung 23.11.2026: eine Notiz, kein Beleginhalt, darum ohne Begründung und auch jetzt noch (I19 gilt für den Inhalt)
        $this->belege->beschreiben($beleg, 'Brötchen Sommerfest, 40 Stück');
        $this->assertSame('Brötchen Sommerfest, 40 Stück', $this->beschreibung($beleg));
        $eintrag = DB::table('aenderungsprotokoll')->where('tabelle', 'beleg')->where('datensatz', (string) $beleg)
            ->orderByDesc('lfd_nr')->first(['aenderungsart', 'alt', 'neu']);
        $this->assertNotNull($eintrag);
        $this->assertSame('Fortschreibung', $eintrag->aenderungsart);
        $this->assertSame('rechnung.pdf', json_decode((string) $eintrag->alt, true)['beschreibung']);

        $this->belege->beschreiben($beleg, '');
        $this->assertNull($this->beschreibung($beleg));

        // Der Inhalt bleibt fest
        $this->expectException(QueryException::class);
        $this->belege->berichtigen($beleg, ['aussteller' => 'Jemand anderes'], 'Tippfehler');
    }

    #[Test]
    public function die_belegsuche_findet_jede_angabe_und_verlangt_jedes_wort(): void
    {
        $krause = $this->mitDatei('k.pdf', 'Brötchen Sommerfest');
        $technik = $this->mitDatei('t.pdf', 'Beamer Ersatzlampe', 'Technik Müller', '1234.50');

        $treffer = fn (string $suche): array => array_keys(Buchungsliste::belegsuche($suche, $this->jahr));

        $this->assertSame([$krause], $treffer('krause'));            // Aussteller
        $this->assertSame([$krause], $treffer('sommerfest'));        // Informationen zum Beleg
        $this->assertSame([$krause], $treffer('84,50'));             // Betrag wie angezeigt
        $this->assertSame([$krause], $treffer('84.50'));             // Betrag mit Punkt
        $this->assertSame([$technik], $treffer('1.234,50'));         // mit Tausenderpunkt
        $this->assertSame([$technik], $treffer('1234,5'));
        $this->assertSame([$technik, $krause], $treffer('R-17'));    // Rechnungsnummer
        $this->assertSame([$technik, $krause], $treffer('01.03.2027'));   // Datum
        $this->assertSame([$technik, $krause], $treffer('rechnung')); // Art
        $nummer = (string) DB::table('beleg')->where('id', $technik)->value('belegnummer');
        $this->assertSame([$technik], $treffer($nummer));            // Belegnummer
        $this->assertSame([$krause], $treffer('krause 84'));         // jedes Wort muss passen
        $this->assertSame([], $treffer('krause beamer'));
        $this->assertSame([], $treffer('100%'));                     // % ist kein Platzhalter

        // Die Auswahl zeigt den Text mit
        $this->assertStringContainsString('Brötchen Sommerfest', Buchungsliste::belegsuche('', nur: [$krause])[$krause]);
    }

    #[Test]
    public function die_belegliste_sucht_ueber_alle_angaben_und_aendert_den_text_ohne_begruendung(): void
    {
        $krause = $this->mitDatei('k.pdf', 'Brötchen Sommerfest');
        $technik = $this->mitDatei('t.pdf', 'Beamer Ersatzlampe', 'Technik Müller', '1234.50');

        Livewire::test(Belegliste::class)
            ->searchTable('sommerfest 84,50')
            ->assertCanSeeTableRecords(Beleg::liste()->where('beleg.id', $krause)->get())
            ->assertCanNotSeeTableRecords(Beleg::liste()->where('beleg.id', $technik)->get());

        Livewire::test(Belegliste::class)
            ->mountAction(TestAction::make('berichtigen')->table(Beleg::liste()->where('beleg.id', $krause)->sole()))
            ->setActionData(['beschreibung' => 'Brötchen und Kuchen'])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame('Brötchen und Kuchen', $this->beschreibung($krause));

        // Wer Datum, Aussteller, Betrag oder Ablageort ändert, begründet das (G10)
        Livewire::test(Belegliste::class)
            ->mountAction(TestAction::make('berichtigen')->table(Beleg::liste()->where('beleg.id', $krause)->sole()))
            ->setActionData(['aussteller' => 'Bäckerei Krause GmbH', 'begruendung' => ''])
            ->callMountedAction()
            ->assertHasActionErrors(['begruendung' => 'required']);
    }
}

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
use App\Models\Buchung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Kassenbuch › Belege und Kassenbuch: Beleg erfassen, zuordnen, Eigenbeleg bestätigen, festschreiben */
final class BelegeOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string PDF = "%PDF-1.4\n% Testrechnung\n%%EOF\n";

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

    private function anmelden(Rolle $rolle, string $name = 'Testperson'): int
    {
        $user = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);

        return $user->id;
    }

    private function buchung(string $betrag = '30.00'): int
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-03-01', $betrag);

        return app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-01', 'Testbeitrag', [$umsatz], [
            new Buchungszeile($betrag, $this->beitrag, Sphaere::Ideell),
        ]);
    }

    private function zeile(int $buchungId): Buchung
    {
        $buchung = Buchung::liste()->find($buchungId);
        $this->assertInstanceOf(Buchung::class, $buchung);

        return $buchung;
    }

    #[Test]
    public function kasse_erfasst_einen_papierbeleg_mit_ablageort(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Belegliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'geschaeftsjahr_id' => $this->jahr,
                'belegart' => 'quittung',
                'belegdatum' => '2027-03-01',
                'aussteller' => 'Testladen',
                'betrag' => '12,50',
                'ablageort' => 'Ordner 2027',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Beleg angelegt');

        $beleg = DB::table('beleg')->sole();
        $this->assertSame(['2027-0001', '12.50', 'Ordner 2027'], [$beleg->belegnummer, $beleg->betrag, $beleg->ablageort]);
    }

    #[Test]
    public function klick_auf_fehlt_ergaenzt_den_beleg_zugeordnet_oder_hochgeladen(): void
    {
        // Audit 22.12.2026, N6: „fehlt“ in der Spalte Beleg war nur Text
        $this->anmelden(Rolle::Kasse);
        $eins = $this->buchung();
        $zwei = $this->buchung('45.00');
        $aktion = TestAction::make('belegErgaenzen');

        // Ohne passenden Beleg steht das Hochladen vorn
        $liste = Livewire::test(Buchungsliste::class)
            ->assertSeeHtml('fu-untere-zeile-link')
            ->mountAction($aktion->table($eins))
            ->assertActionDataSet(['weg' => 'hochladen', 'belegdatum' => '2027-03-01']);
        $liste->setActionData(['belegart' => 'quittung', 'datei' => UploadedFile::fake()->createWithContent('quittung.pdf', self::PDF)])
            ->callMountedAction()->assertHasNoActionErrors()->assertNotified('Beleg angelegt und zugeordnet');
        $beleg = (int) DB::table('beleg')->sole()->id;
        $this->assertSame([$eins], DB::table('belegverknuepfung')->where('beleg_id', $beleg)->pluck('buchung_id')->all());

        // Ein vorhandener Beleg geht im selben Fenster
        Livewire::test(Buchungsliste::class)
            ->callAction($aktion->table($zwei), ['weg' => 'zuordnen', 'beleg_ids' => [$beleg]])
            ->assertHasNoActionErrors()->assertNotified('Zugeordnet')
            // Mit Beleg gibt es nichts mehr zu ergänzen, die Spalte verweist auf den Beleg
            ->assertActionHidden($aktion->table($zwei));
        $this->assertNotNull($this->zeile($zwei)->belege);
    }

    #[Test]
    public function ohne_recht_zu_buchen_bleibt_fehlt_text(): void
    {
        $this->anmelden(Rolle::Kasse);
        $this->buchung();
        $pruefung = $this->mitZweitemFaktor($this->konto('Prüfperson'));
        $this->aktiveRolle($pruefung, Rolle::Kassenpruefung, bezug: '[2027-01-01,2028-01-01)');
        $this->actingAs($pruefung);

        Livewire::test(Buchungsliste::class)->assertSee('fehlt')->assertDontSeeHtml('fu-untere-zeile-link');
    }

    #[Test]
    public function betrag_null_meldet_das_feld_statt_der_datenbank(): void
    {
        // 23.11.2026: vorher kam „violates check constraint beleg_betrag_check“ nach dem Speichern
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Belegliste::class)
            ->callAction(TestAction::make('anlegen')->table(), [
                'geschaeftsjahr_id' => $this->jahr,
                'belegart' => 'kontoauszug',
                'belegdatum' => '2027-03-01',
                'betrag' => '0,00',
                'ablageort' => 'Ordner 2027',
            ])
            ->assertHasActionErrors(['betrag']);

        $this->assertSame(0, DB::table('beleg')->count());
    }

    #[Test]
    public function beleg_zur_buchung_hochladen_und_festschreiben(): void
    {
        $this->anmelden(Rolle::Kasse);
        $buchung = $this->buchung();

        Livewire::test(Buchungsliste::class)
            ->assertActionDisabled(TestAction::make('festschreiben')->table($this->zeile($buchung)))
            ->callAction(TestAction::make('hochladen')->table($this->zeile($buchung)), [
                'belegart' => 'rechnung',
                'belegdatum' => '2027-02-27',
                'aussteller' => 'Testladen',
                'datei' => UploadedFile::fake()->createWithContent('Rechnung.pdf', self::PDF),
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Beleg angelegt und zugeordnet');

        $this->assertSame([], Storage::disk('local')->allFiles('hochladen'));
        $this->assertSame('2027-0001', $this->zeile($buchung)->belege);

        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('festschreiben')->table($this->zeile($buchung)))
            ->assertNotified('Festgeschrieben');
        $this->assertSame('festgeschrieben', DB::table('buchung')->where('id', $buchung)->value('status'));
    }

    #[Test]
    public function festschreiben_mehrerer_ist_alles_oder_nichts(): void
    {
        $this->anmelden(Rolle::Kasse);
        $mitBeleg = $this->buchung('30.00');
        $ohneBeleg = $this->buchung('40.00');
        $belege = app(Belege::class);
        $belege->verknuepfen($belege->anlegen($this->jahr, 'kontoauszug', '2027-03-31', ablageort: 'Auszüge'), $mitBeleg);

        Livewire::test(Buchungsliste::class)
            ->selectTableRecords([$mitBeleg, $ohneBeleg])
            // Schon im Dialog, mit der Nummer, und ohne Knopf (Audit 22.12.2026, N11)
            ->mountAction(TestAction::make('festschreiben')->table()->bulk())
            ->assertMountedActionModalSee("Er fehlt bei Buchung Nr. {$ohneBeleg}.")
            ->assertMountedActionModalDontSeeHtml('type="submit"')
            ->callMountedAction()
            ->assertNotified('Nicht möglich');
        $this->assertSame(0, DB::table('buchung')->where('status', 'festgeschrieben')->count());

        Livewire::test(Buchungsliste::class)->selectTableRecords([$mitBeleg])
            ->mountAction(TestAction::make('festschreiben')->table()->bulk())
            ->assertMountedActionModalDontSee('Er fehlt bei')->assertMountedActionModalSeeHtml('type="submit"')->callMountedAction()->assertNotified('1 Buchung festgeschrieben');

        Livewire::test(Buchungsliste::class)
            ->filterTable('beleg', 'fehlt')
            ->assertCanSeeTableRecords(Buchung::liste()->whereKey($ohneBeleg)->get())
            ->assertCanNotSeeTableRecords(Buchung::liste()->whereKey($mitBeleg)->get());
    }

    #[Test]
    public function eigenbeleg_bestaetigt_eine_zweite_person_aus_dem_vorstand(): void
    {
        $this->anmelden(Rolle::Kasse, 'Kasse');
        Livewire::test(Belegliste::class)
            ->callAction(TestAction::make('eigenbeleg')->table(), [
                'geschaeftsjahr_id' => $this->jahr,
                'belegdatum' => '2027-03-01',
                'aussteller' => 'Testperson',
                'betrag' => '8,00',
                'begruendung' => 'Parkautomat ohne Quittung',
            ])
            ->assertHasNoActionErrors();
        $beleg = Beleg::liste()->sole();

        Livewire::test(Belegliste::class)
            ->assertActionDisabled(TestAction::make('bestaetigen')->table($beleg));

        // Der Vorstand sieht im Reiter nur die Eigenbelege und bestätigt
        $this->anmelden(Rolle::Vorstand, 'Vorstand');
        $papier = app(Belege::class)->anlegen($this->jahr, 'quittung', '2027-03-01', ablageort: 'Ordner');
        Livewire::test(Belegliste::class)
            ->assertCanNotSeeTableRecords(Beleg::liste()->whereKey($papier)->get())
            ->callAction(TestAction::make('bestaetigen')->table($beleg))
            ->assertNotified('Bestätigt');

        $this->assertNotNull(DB::table('beleg')->where('id', $beleg->id)->value('bestaetigt_von'));
    }

    #[Test]
    public function ohne_kassenrechte_kein_reiter_belege(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);

        $this->get(Belegliste::getUrl())->assertForbidden();
    }
}

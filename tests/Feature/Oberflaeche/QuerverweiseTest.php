<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Dokumente\Bezugsrolle;
use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Querverweise;
use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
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
use App\Mitglieder\Mitgliedsarten;
use App\Models\Beleg;
use App\Models\Buchung;
use App\Models\Dokument;
use App\Models\Kontoumsatz;
use App\Partner\Partnerverwaltung;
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

/** Links zwischen den Listen (Kontoumsatz, Buchung, Beleg, Dokument, Partner) und die kurzen Wege zur Aufnahme */
final class QuerverweiseTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private const string PDF = "%PDF-1.4\n% Testrechnung\n%%EOF\n";

    private int $jahr;

    private int $giro;

    private int $beitrag;

    private int $partner;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        Storage::fake('local');

        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->beitrag = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
        $this->partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Lia', 'nachname' => 'Verweistest']);
    }

    private function anmelden(Rolle $rolle, ?string $bezug = null): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, $rolle, bezug: $bezug);
        $this->actingAs($user);
    }

    /** @return array{umsatz: int, buchung: int} */
    private function gebucht(): array
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-03-01', '30.00');
        $buchung = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-03-01', 'Testbeitrag', [$umsatz], [
            new Buchungszeile('30.00', $this->beitrag, Sphaere::Ideell, partner: $this->partner),
        ]);

        return ['umsatz' => $umsatz, 'buchung' => $buchung];
    }

    private function dokument(string $titel, ?string $art = null): int
    {
        $pfad = (string) tempnam(sys_get_temp_dir(), 'dok');
        file_put_contents($pfad, self::PDF);
        try {
            return app(Dokumente::class)->ablegen($pfad, 'datei.pdf', $titel, Eingangsweg::Upload, '2027-03-10', $art);
        } finally {
            unlink($pfad);
        }
    }

    #[Test]
    public function kontoumsatz_buchung_und_beleg_verweisen_aufeinander(): void
    {
        $this->anmelden(Rolle::Kasse);
        ['umsatz' => $umsatz, 'buchung' => $buchung] = $this->gebucht();
        $beleg = app(Belege::class)->anlegen($this->jahr, 'rechnung', '2027-03-01', ablageort: 'Ordner 1');
        app(Belege::class)->verknuepfen($beleg, $buchung);

        // Kontoumsatz → Buchung: öffnet dort „Ansehen“
        $zurBuchung = (string) Querverweise::buchung($buchung);
        $this->assertStringContainsString('tableAction=ansehen', $zurBuchung);
        Livewire::test(Kontoumsatzliste::class)
            ->assertTableColumnStateSet('buchung_id', $buchung, Kontoumsatz::liste()->find($umsatz));
        $zumUmsatz = Querverweise::kontoumsatz($umsatz) ?? $this->fail('kein Link zum Umsatz');
        $zumBeleg = Querverweise::beleg($beleg) ?? $this->fail('kein Link zum Beleg');
        $zumPartner = Querverweise::partner($this->partner) ?? $this->fail('kein Link zum Partner');
        Livewire::withQueryParams(['tableAction' => 'ansehen', 'tableActionRecord' => $buchung])->test(Buchungsliste::class)
            ->call('loadTable')->call('mountDefaultActions')
            ->assertMountedActionModalSee('Buchung Nr. '.$buchung)
            // Ansehen → der Umsatz als Fenster darüber (24.11.2026); zum Papierbeleg und zum Partner der Zeile als Link
            ->assertMountedActionModalSee('umsatzAnsehen', false)
            ->assertMountedActionModalDontSee($zumUmsatz, false)
            ->assertMountedActionModalSee($zumBeleg, false)
            ->assertMountedActionModalSee('Lia Verweistest')
            ->assertMountedActionModalSee($zumPartner, false);

        // Der Filter „nur dieser Eintrag“ in Kontoumsätzen und Belegen
        $anderer = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-03-02', '5.00');
        Livewire::withQueryParams(['tableFilters' => ['nr' => ['nr' => $umsatz]]])->test(Kontoumsatzliste::class)
            ->assertCanSeeTableRecords([Kontoumsatz::liste()->find($umsatz)])
            ->assertCanNotSeeTableRecords([Kontoumsatz::liste()->find($anderer)]);

        // Buchung mit genau einem Beleg: die Spalte kennt ihn; Beleg mit genau einer Buchung ebenso
        $this->assertSame($beleg, Buchung::liste()->findOrFail($buchung)->einziger_beleg_id);
        $this->assertSame($buchung, Beleg::liste()->findOrFail($beleg)->einzige_buchung_id);
        Livewire::withQueryParams(['tableFilters' => ['beleg' => ['nr' => $beleg]]])->test(Buchungsliste::class)
            ->assertCanSeeTableRecords([Buchung::liste()->findOrFail($buchung)]);
        Livewire::withQueryParams(['tableFilters' => ['nr' => ['nr' => $beleg]]])->test(Belegliste::class)
            ->assertCanSeeTableRecords([Beleg::liste()->findOrFail($beleg)]);
    }

    #[Test]
    public function ohne_recht_auf_das_ziel_gibt_es_keinen_link(): void
    {
        ['buchung' => $buchung] = $this->gebucht();

        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->assertNull(Querverweise::buchung($buchung));
        $this->assertNull(Querverweise::kontoumsatz(1));
        $this->assertNotNull(Querverweise::partner($this->partner));

        $this->anmelden(Rolle::Betriebspruefung, '[2027-01-01,2028-01-01)');
        $this->assertNotNull(Querverweise::buchung($buchung));
        $this->assertNull(Querverweise::partner($this->partner));
    }

    #[Test]
    public function rechnung_als_beleg_erfassen_und_danach_steht_die_belegnummer_da(): void
    {
        $this->anmelden(Rolle::Kasse);
        $dokument = $this->dokument('Rechnung Bäckerei', 'rechnung');

        Livewire::test(Dokumentliste::class)
            ->assertActionVisible(TestAction::make('alsBeleg')->table($dokument))
            ->mountAction(TestAction::make('alsBeleg')->table($dokument))
            ->assertSchemaStateSet(['belegart' => 'rechnung', 'belegdatum' => '2027-03-10', 'geschaeftsjahr_id' => $this->jahr], 'mountedActionSchema0')
            ->fillForm(['aussteller' => 'Bäckerei', 'betrag' => '12,50'], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $beleg = DB::table('beleg')->where('dokument_id', $dokument)->sole();
        $this->assertSame(['rechnung', 'Bäckerei', '12.50'], [$beleg->belegart, $beleg->aussteller, $beleg->betrag]);

        $zeile = Dokument::liste()->findOrFail($dokument);
        $this->assertSame([(int) $beleg->id, $beleg->belegnummer], [$zeile->beleg_id, $zeile->belegnummer]);
        Livewire::test(Dokumentliste::class)
            ->assertActionHidden(TestAction::make('alsBeleg')->table($dokument))
            ->assertTableColumnStateSet('belegnummer', $beleg->belegnummer, $zeile);

        // Ein Brief ohne passende Belegart bekommt den Knopf gar nicht
        $brief = $this->dokument('Kündigungsschreiben', 'kuendigung');
        Livewire::test(Dokumentliste::class)->assertActionHidden(TestAction::make('alsBeleg')->table($brief));
    }

    #[Test]
    public function aus_der_partneransicht_abgelegt_ist_das_dokument_dort_zu_sehen(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->assertActionVisible('dokumentAblegen')
            ->assertSee('Keine abgelegt.');

        Livewire::test(Dokumentliste::class)
            ->callAction(TestAction::make('ablegen')->table()->arguments(['partner' => $this->partner]), [
                'dateien' => [UploadedFile::fake()->createWithContent('Rechnung.pdf', self::PDF)],
                'titel' => 'Kündigung Verweistest',
                'eingangsweg' => 'Upload',
                'eingangsdatum' => '2027-03-14',
                'dokumentklasse' => 'kuendigung',
                'rolle' => Bezugsrolle::Betrifft->value,
            ])
            ->assertHasNoActionErrors();

        $dokument = (int) DB::table('dokument')->where('titel', 'Kündigung Verweistest')->value('id');
        $this->assertSame($this->partner, (int) DB::table('dokument_bezug')->where('dokument_id', $dokument)->value('partner_id'));
        $this->assertSame($this->partner, Dokument::liste()->findOrFail($dokument)->einziger_partner_id);

        Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->assertSee('Kündigung Verweistest')
            ->assertSee((string) Querverweise::dokument($dokument));
    }

    #[Test]
    public function neues_mitglied_nimmt_einen_vorhandenen_partner_aus_dem_dublettenhinweis_auf(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Verweistest-Art', true, false);

        // Aufnahme in einer Maske, ohne vorgeschaltete Partnersuche (20.11.2026); danach die Partneransicht
        Livewire::test(Mitgliederliste::class)
            ->callAction(TestAction::make('neuesMitglied')->table(), ['partner_id' => $this->partner, 'mitgliedsart' => $art, 'ab' => now()->toDateString()])
            ->assertHasNoActionErrors()
            ->assertRedirect(PartnerAnsicht::getUrl(['partner' => $this->partner]));
        $this->assertTrue(DB::table('mitgliedschaft')->where('partner_id', $this->partner)->exists());

        $this->anmelden(Rolle::Kasse);
        Livewire::test(Mitgliederliste::class)->assertActionDisabled(TestAction::make('neuesMitglied')->table());
    }
}

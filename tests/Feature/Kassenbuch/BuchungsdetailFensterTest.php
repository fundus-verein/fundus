<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Dokumente\Dokumente;
use App\Dokumente\Eingangsweg;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\PostUndDokumente\Dokumentliste;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoauszuege;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Zugang\Rolle;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Contracts\View\View;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Im Buchungsfenster nachvollziehen, ohne die Seite zu verlassen (24.11.2026): Kontoumsatz samt Auszug und
 * Beleg-PDF öffnen sich als Fenster über der Buchung, Storno und stornierte Buchung wechseln im selben Fenster.
 */
final class BuchungsdetailFensterTest extends TestCase
{
    use DatabaseTransactions;
    use ErfundeneKontoauszuege;
    use MitRollen;

    private int $jahr;

    private int $kategorie;

    /** @var list<int> */
    private array $umsaetze;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro', iban: 'DE02 1203 0000 0000 2020 51');
        $this->kategorie = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Beides, Sphaere::Ideell);

        $pfad = tempnam(sys_get_temp_dir(), 'test').'.xml';
        file_put_contents($pfad, self::camt053([
            ['tag' => '2027-02-01', 'betrag' => '10.22', 'name' => 'Erika Beispiel', 'iban' => self::MITGLIED_IBAN, 'zweck' => 'Beitrag 2027', 'ref' => 'BANK-0001'],
            ['tag' => '2027-02-03', 'betrag' => '-4.90', 'name' => 'Testbank', 'zweck' => 'Kontoführung', 'ref' => 'BANK-0002'],
        ]));
        app(Kontoauszuege::class)->einlesen($pfad, 'auszug.xml');
        $this->umsaetze = array_values(array_map(intval(...), DB::table('kontoumsatz')->where('geldkonto_id', $giro)->orderBy('id')->pluck('id')->all()));

        $user = $this->mitZweitemFaktor($this->konto('Kassenwart'));
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->actingAs($user);
    }

    private function buchung(int $umsatz, string $betrag): int
    {
        return app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2027-02-01', 'Beitrag', [$umsatz],
            [new Buchungszeile($betrag, $this->kategorie, Sphaere::Ideell)]);
    }

    private function dokument(string $titel): int
    {
        $datei = UploadedFile::fake()->createWithContent($titel.'.pdf', "%PDF-1.4\n% {$titel}\n%%EOF\n");

        return app(Dokumente::class)->ablegen($datei->getRealPath(), $titel.'.pdf', $titel, Eingangsweg::Upload, '2027-02-01', 'rechnung');
    }

    /**
     * Überschrift, Inhalt und Fußknöpfe des obersten Fensters. Filament 5 zeichnet Fenster in einem eigenen Teil
     * (wire:partial), den html() im Test nicht enthält; darum direkt aus der Aktion.
     *
     * @param  Testable<Buchungsliste>  $test
     */
    private static function fenster(Testable $test): string
    {
        $aktion = $test->instance()->getMountedAction();
        self::assertNotNull($aktion);
        $inhalt = $aktion->getModalContent();

        $html = match (true) {
            $inhalt instanceof View => $inhalt->render(),
            $inhalt instanceof Htmlable => $inhalt->toHtml(),
            default => (string) $inhalt,
        };

        $ueberschrift = $aktion->getModalHeading();
        $knoepfe = array_map(fn (Action|ActionGroup $knopf): string => $knopf instanceof Action ? e($knopf->getLabel()) : '',
            $aktion->getExtraModalFooterActions());

        return ($ueberschrift instanceof Htmlable ? $ueberschrift->toHtml() : (string) $ueberschrift).'|'.$html.'|'.implode(',', $knoepfe);
    }

    #[Test]
    public function umsatz_fenster_zeigt_bankangaben_und_den_auszug(): void
    {
        $id = $this->buchung($this->umsaetze[0], '10.22');

        $test = Livewire::test(Buchungsliste::class)
            ->mountAction([TestAction::make('ansehen')->table($id), TestAction::make('umsatzAnsehen')->arguments(['umsatz' => $this->umsaetze[0]])])
            ->assertActionMounted([TestAction::make('ansehen')->table($id), TestAction::make('umsatzAnsehen')]);

        $fenster = self::fenster($test);
        $this->assertStringContainsString('Kontoumsatz vom 01.02.2027 zu Buchung Nr. '.$id, $fenster);
        $this->assertStringContainsString('BANK-0001', $fenster);
        $this->assertStringContainsString('Beitrag 2027', $fenster);
        // Der ganze Auszug, auch der andere Umsatz; der eigene hervorgehoben
        $this->assertStringContainsString('Kontoführung', $fenster);
        $this->assertStringContainsString('scrollIntoView', $fenster);
    }

    #[Test]
    public function umsatz_einer_anderen_buchung_zeigt_das_fenster_nicht(): void
    {
        $id = $this->buchung($this->umsaetze[0], '10.22');
        $this->buchung($this->umsaetze[1], '-4.90');

        $fenster = self::fenster(Livewire::test(Buchungsliste::class)
            ->mountAction([TestAction::make('ansehen')->table($id), TestAction::make('umsatzAnsehen')->arguments(['umsatz' => $this->umsaetze[1]])]));

        $this->assertStringContainsString('Diesen Umsatz gibt es nicht mehr.', $fenster);
        $this->assertStringNotContainsString('BANK-0002', $fenster);
    }

    #[Test]
    public function beleg_und_anlage_oeffnen_die_vorschau_im_fenster(): void
    {
        $id = $this->buchung($this->umsaetze[0], '10.22');
        $rechnung = $this->dokument('Rechnung Krause');
        app(Belege::class)->verknuepfen(app(Belege::class)->anlegen($this->jahr, 'rechnung', '2027-02-01', 'Krause', '10.22', $rechnung), $id);
        $version = (int) DB::table('dokument_version')->where('dokument_id', $rechnung)->value('id');

        $fenster = self::fenster(Livewire::test(Buchungsliste::class)
            ->mountAction([TestAction::make('ansehen')->table($id), TestAction::make('dokumentAnsehen')->arguments(['dokument' => $rechnung])]));
        $this->assertStringContainsString('Rechnung Krause', $fenster);
        $this->assertStringContainsString(e(Dokumentliste::dateiadresse($version)), $fenster);
        $this->assertStringContainsString('Herunterladen,In neuem Tab öffnen,Unter Dokumente öffnen', $fenster);

        // Im Fenster der Buchung ist der Beleg ein Knopf, kein Link zur rohen Datei mehr
        $buchungsfenster = self::fenster(Livewire::test(Buchungsliste::class)->mountAction(TestAction::make('ansehen')->table($id)));
        $this->assertStringContainsString('dokumentAnsehen', $buchungsfenster);
        $this->assertStringContainsString('umsatzAnsehen', $buchungsfenster);
        $this->assertStringNotContainsString('target="_blank" rel="noopener" class="verweis">Datei', $buchungsfenster);
    }

    #[Test]
    public function fremdes_dokument_zeigt_das_fenster_nicht(): void
    {
        $id = $this->buchung($this->umsaetze[0], '10.22');
        $fremd = $this->dokument('Fremde Rechnung');

        $fenster = self::fenster(Livewire::test(Buchungsliste::class)
            ->mountAction([TestAction::make('ansehen')->table($id), TestAction::make('dokumentAnsehen')->arguments(['dokument' => $fremd])]));

        $this->assertStringContainsString('Dieses Dokument gibt es nicht oder es ist nicht sichtbar.', $fenster);
        $this->assertStringNotContainsString('Herunterladen', $fenster);
    }

    #[Test]
    public function storno_wechselt_im_selben_fenster(): void
    {
        $id = $this->buchung($this->umsaetze[0], '10.22');
        app(Belege::class)->verknuepfen(app(Belege::class)->anlegen($this->jahr, 'rechnung', '2027-02-01', 'Krause', '10.22', ablageort: 'Ordner'), $id);
        app(Buchungen::class)->festschreiben([$id]);
        $storno = app(Buchungen::class)->stornieren($id, '2027-02-05', 'Doppelt gebucht');

        Livewire::test(Buchungsliste::class)
            ->callAction([TestAction::make('ansehen')->table($id), TestAction::make('stornoWechseln')], [], ['stornoWechseln' => ['buchung' => $storno]])
            ->assertActionMounted(TestAction::make('ansehen')->table($storno))
            ->call('unmountAction')
            // Nur Storno und stornierte Buchung, keine beliebige Nummer
            ->callAction([TestAction::make('ansehen')->table($storno), TestAction::make('stornoWechseln')], [], ['stornoWechseln' => ['buchung' => $id + 1000]])
            ->assertActionMounted(TestAction::make('ansehen')->table($storno));
    }
}

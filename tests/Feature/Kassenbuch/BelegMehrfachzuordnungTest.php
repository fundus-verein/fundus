<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Belegliste;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\Kassenbuch\Kategorienliste;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Kassenbuch\Belege;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Eigenbelegdruck;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Models\Beleg;
use App\Models\Kontoumsatz;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Beleg ↔ Buchung n:m in der Oberfläche (Fachkonzept 10.7 Schritt 4, 23.11.2026): ein Kontoauszug für viele
 * Buchungen, mehrere Rechnungen für eine Auslagenerstattung. Dazu das Eigenbeleg-PDF (10.6) und die Tabelle, die nach
 * einem Dialog den neuen Stand zeigt.
 */
final class BelegMehrfachzuordnungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $jahr;

    private int $giro;

    private int $beitrag;

    private \Closure $repeaterZurueck;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        Storage::fake('dokumente');
        $this->repeaterZurueck = Repeater::fake();
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
        $this->beitrag = app(Buchungskategorien::class)->mitSphaere('2027-01-01', 'Testbeitrag', Richtung::Beides, Sphaere::Ideell);
    }

    protected function tearDown(): void
    {
        ($this->repeaterZurueck)();
        parent::tearDown();
    }

    private function anmelden(Rolle $rolle = Rolle::Kasse, string $name = 'Testperson'): void
    {
        $user = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($user, $rolle);
        $this->actingAs($user);
    }

    private function buchung(string $datum, string $betrag = '30.00'): int
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, $datum, $betrag);

        return app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, $datum, 'Testbuchung', [$umsatz], [
            new Buchungszeile($betrag, $this->beitrag, Sphaere::Ideell),
        ]);
    }

    /** @return list<int> */
    private function belegeDerBuchung(int $buchung): array
    {
        return array_values(array_map(intval(...), DB::table('belegverknuepfung')->where('buchung_id', $buchung)->orderBy('beleg_id')->pluck('beleg_id')->all()));
    }

    #[Test]
    public function tabelle_zeigt_nach_dem_dialog_den_neuen_beginn(): void
    {
        $this->anmelden();
        $id = app(Buchungskategorien::class)->mitSphaere('2026-06-01', 'Zinsen', Richtung::Einnahme, Sphaere::Vermoegensverwaltung);

        // Dieselbe Seite wie im Browser: erst zeichnen, dann der Dialog. Vorher zeigte sie den Stand von davor.
        Livewire::test(Kategorienliste::class)
            ->assertSee('01.06.2026')
            ->callAction(TestAction::make('aendern')->table((string) $id), [
                'ab' => '2026-02-01', 'bezeichnung' => 'Zinsen', 'richtung' => Richtung::Einnahme->value,
                'vorschlagsart' => 'sphaere', 'standard_sphaere' => Sphaere::Vermoegensverwaltung->value,
                'folge' => 'erhalten', 'kommentar' => 'Beginn vorverlegt',
            ])
            ->assertHasNoFormErrors()
            ->assertSee('01.02.2026')
            ->assertDontSee('01.06.2026');
    }

    #[Test]
    public function kontoauszug_belegt_alle_buchungen_seines_monats_in_einem_schritt(): void
    {
        $this->anmelden();
        $maerz = [$this->buchung('2027-03-02'), $this->buchung('2027-03-15'), $this->buchung('2027-03-31')];
        $april = $this->buchung('2027-04-01');
        $auszug = app(Belege::class)->anlegen($this->jahr, 'kontoauszug', '2027-03-31', ablageort: 'Auszüge 2027');
        app(Belege::class)->verknuepfen($auszug, $maerz[0]);   // schon verknüpft: bleibt, wird nicht doppelt

        Livewire::test(Belegliste::class)
            ->mountAction(TestAction::make('buchungen')->table(Beleg::liste()->findOrFail($auszug)))
            ->assertSchemaStateSet(['geldkonto_id' => $this->giro, 'von' => '2027-03-01', 'bis' => '2027-03-31',
                'buchung_ids' => [$maerz[1], $maerz[2]]], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoFormErrors()
            ->assertNotified('2 Buchungen zugeordnet');

        foreach ($maerz as $buchung) {
            $this->assertSame([$auszug], $this->belegeDerBuchung($buchung));
        }
        $this->assertSame([], $this->belegeDerBuchung($april));
    }

    #[Test]
    public function sammelaktion_ordnet_einen_beleg_allen_markierten_buchungen_zu(): void
    {
        $this->anmelden();
        $a = $this->buchung('2027-03-02');
        $b = $this->buchung('2027-03-03');
        $c = $this->buchung('2027-03-04');
        $auszug = app(Belege::class)->anlegen($this->jahr, 'kontoauszug', '2027-03-31', ablageort: 'Auszüge 2027');

        Livewire::test(Buchungsliste::class)
            ->selectTableRecords([$a, $c])
            ->callAction(TestAction::make('beleg')->table()->bulk(), ['beleg_ids' => [$auszug]])
            ->assertHasNoFormErrors()
            ->assertNotified('2 Verknüpfungen angelegt');

        $this->assertSame([[$auszug], [], [$auszug]], [$this->belegeDerBuchung($a), $this->belegeDerBuchung($b), $this->belegeDerBuchung($c)]);
    }

    #[Test]
    public function auslagenerstattung_bekommt_mehrere_rechnungen_auf_einmal(): void
    {
        $this->anmelden();
        $belege = app(Belege::class);
        $r1 = $belege->anlegen($this->jahr, 'rechnung', '2027-03-01', 'Baumarkt', '12.50', ablageort: 'Ordner 1');
        $r2 = $belege->anlegen($this->jahr, 'rechnung', '2027-03-02', 'Schreibwaren', '17.50', ablageort: 'Ordner 1');

        // im Dialog „Umsatz buchen“
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2027-03-05', '-30.00');
        Livewire::test(Kontoumsatzliste::class)
            ->callAction(TestAction::make('buchen')->table(Kontoumsatz::liste()->findOrFail($umsatz)), [
                'buchungsdatum' => '2027-03-05', 'buchungstext' => 'Auslagen Lehrerin',
                'zeilen' => [['betrag' => '-30,00', 'kategorie' => $this->beitrag, 'sphaere' => 'ideell']],
                'beleg_ids' => [$r1, $r2],
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Gebucht');
        $buchung = (int) DB::table('buchung')->orderByDesc('id')->value('id');
        $this->assertSame([$r1, $r2], $this->belegeDerBuchung($buchung));

        // und nachträglich an einer Buchung
        $r3 = $belege->anlegen($this->jahr, 'quittung', '2027-03-03', 'Bäckerei', '5.00', ablageort: 'Ordner 1');
        $r4 = $belege->anlegen($this->jahr, 'quittung', '2027-03-04', 'Kiosk', '5.00', ablageort: 'Ordner 1');
        $andere = $this->buchung('2027-03-06', '-10.00');
        Livewire::test(Buchungsliste::class)
            ->callAction(TestAction::make('beleg')->table($andere), ['beleg_ids' => [$r3, $r4]])
            ->assertHasNoFormErrors()
            ->assertNotified('Zugeordnet');
        $this->assertSame([$r3, $r4], $this->belegeDerBuchung($andere));
    }

    #[Test]
    public function eigenbeleg_bekommt_ein_pdf_und_bei_bestaetigung_eine_neue_version(): void
    {
        $this->anmelden();
        $beleg = app(Belege::class)->eigenbelegAnlegen($this->jahr, '2027-03-01', 'Testperson', '30.00', 'Quittung verloren');

        $dokument = DB::table('dokument')->where('id', DB::table('beleg')->where('id', $beleg)->value('dokument_id'))->sole();
        $this->assertSame(['systembeleg', 'System'], [$dokument->dokumentklasse, $dokument->eingangsweg]);
        $this->assertSame(1, DB::table('dokument_version')->where('dokument_id', $dokument->id)->count());

        $this->anmelden(Rolle::Vorsitz, 'Zweite Person');
        app(Belege::class)->eigenbelegBestaetigen($beleg);
        $this->assertSame(['Eigenbeleg bestätigt'], DB::table('dokument_version')->where('dokument_id', $dokument->id)
            ->whereNotNull('grund')->pluck('grund')->all());
    }

    #[Test]
    public function eigenbeleg_pdf_hat_unterschriftsfelder_nur_auf_wunsch(): void
    {
        $this->anmelden();
        $beleg = app(Belege::class)->eigenbelegAnlegen($this->jahr, '2027-03-01', 'Testperson', '30.00', 'Quittung verloren');
        $druck = app(Eigenbelegdruck::class);

        // Vorgabe papierlos (10.6): keine Felder, dafür wer angelegt hat und der Hinweis aufs Änderungsprotokoll
        $ohne = $this->pdfText($druck->pdf($beleg, '2027-03-02'));
        $this->assertStringNotContainsString('Ort, Datum, Unterschrift', $ohne);
        $this->assertStringContainsString('Testperson am', $ohne);
        $this->assertStringContainsString('gültig ohne Unterschrift', $ohne);

        app(Vereinsparameter::class)
            ->festlegen('kassenbuch.eigenbeleg_unterschriftsfelder', '2027-03-05', true, heute: '2027-03-01');
        $this->assertStringNotContainsString('Ort, Datum, Unterschrift', $this->pdfText($druck->pdf($beleg, '2027-03-04')));
        $mit = $this->pdfText($druck->pdf($beleg, '2027-03-05'));
        $this->assertStringContainsString('Ort, Datum, Unterschrift', $mit);
        $this->assertStringNotContainsString('gültig ohne Unterschrift', $mit);
    }

    private function pdfText(string $pdf): string
    {
        $datei = (string) tempnam(sys_get_temp_dir(), 'eigenbeleg-test');
        try {
            file_put_contents($datei, $pdf);
            $prozess = new Process(['pdftotext', '-enc', 'UTF-8', '-q', $datei, '-']);
            $prozess->mustRun();

            // Zeilenumbrüche des Satzes ausgleichen, damit Wortgruppen über Zeilen hinweg gefunden werden
            return (string) preg_replace('/\s+/u', ' ', $prozess->getOutput());
        } finally {
            @unlink($datei);
        }
    }

    #[Test]
    public function alte_eigenbelege_bekommen_ihr_pdf_auch_an_festgeschriebener_buchung(): void
    {
        $this->anmelden();
        $buchung = $this->buchung('2027-03-01');
        // Ein Eigenbeleg von vor dieser Fassung: ohne Datei, ohne Zweitfreigabe, Buchung festgeschrieben
        $beleg = (int) DB::transaction(function (): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');

            return (int) DB::table('beleg')->insertGetId([
                'geschaeftsjahr_id' => $this->jahr, 'belegnummer' => '2027-0099', 'belegart' => 'eigenbeleg', 'belegdatum' => '2027-03-01',
                'aussteller' => 'Testperson', 'betrag' => '30.00', 'eigenbeleg_begruendung' => 'Quittung verloren',
                'ohne_zweitfreigabe' => true, 'angelegt_von' => auth()->id(),
            ]);
        });
        app(Belege::class)->verknuepfen($beleg, $buchung);
        app(Buchungen::class)->festschreiben([$buchung]);

        $this->assertSame(0, Artisan::call('fundus:eigenbelege-nacherstellen'));
        $dokument = DB::table('beleg')->where('id', $beleg)->value('dokument_id');
        $this->assertNotNull($dokument);
        $this->assertSame('systembeleg', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));

        // Ein zweiter Lauf findet nichts mehr, und den Inhalt schützt I19 weiterhin
        $this->assertSame(['erstellt' => 0, 'fehler' => []], app(Eigenbelegdruck::class)->nacherstellen());
        $this->expectExceptionMessage('I19');
        DB::transaction(fn () => DB::table('beleg')->where('id', $beleg)->update(['betrag' => '31.00']));
    }
}

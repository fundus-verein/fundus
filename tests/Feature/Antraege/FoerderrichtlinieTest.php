<?php

declare(strict_types=1);

namespace Tests\Feature\Antraege;

use App\Antraege\Antraege;
use App\Antraege\Antragsarten;
use App\Antraege\Antragsstatus;
use App\Antraege\Foerderrichtlinie;
use App\Antraege\Foerderstufen;
use App\Filament\Seiten\Vorstand\Antragsakte;
use App\Filament\Seiten\Vorstand\Antragsliste;
use App\Filament\Seiten\Vorstand\Foerderstufenliste;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Förderrichtlinie beim Entscheiden: Stufen, Kleinförderung allein, Stückelung, Fördervolumen (Fachkonzept 13.8, 13.9) */
final class FoerderrichtlinieTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Antraege $antraege;

    private int $vorstand;

    private int $schule;

    protected function setUp(): void
    {
        parent::setUp();
        $this->antraege = app(Antraege::class);
        $this->vorstand = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        $this->schule = app(Partnerverwaltung::class)->organisationAnlegen('2026-01-01', ['name' => 'Grundschule Richtlinie']);
        $this->travelTo('2026-03-15');
    }

    private function als(Rolle $rolle): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson '.$rolle->value));
        $this->aktiveRolle($user, $rolle, '2020-01-01');
        $this->actingAs($user);
    }

    private function antrag(string $betrag, string $eingang = '2026-03-02', bool $inBeratung = false): int
    {
        $id = $this->antraege->erfassen($this->schule, app(Antragsarten::class)->id('kleinfoerderung'), $eingang, 'koerperschaft',
            'Bastelmaterial', 'Papier und Kleber für die Bastel-AG.', $betrag, zeitraumAb: '2026-04-01', zeitraumBis: '2026-04-30');
        if ($inBeratung) {
            $this->antraege->statusWechseln($id, Antragsstatus::InVorpruefung);
            $this->antraege->statusWechseln($id, Antragsstatus::InBeratung);
        }

        return $id;
    }

    private function festlegen(string $schluessel, string $ab, mixed $wert): void
    {
        app(Vereinsparameter::class)->festlegen($schluessel, $ab, $wert, grundlage: 'Förderrichtlinie (Test)', kommentar: 'Test', heute: $ab);
    }

    private function kleinAllein(int $id, string $ergebnis = 'bewilligt', ?string $begruendung = null): int
    {
        return $this->antraege->entscheiden($id, $ergebnis, $this->vorstand, '2026-03-10', 'einzelentscheidung', begruendung: $begruendung);
    }

    #[Test]
    public function stufe_richtet_sich_nach_der_liste_am_eingangstag(): void
    {
        $stufen = app(Foerderstufen::class);
        $klein = DB::table('foerderstufe')->where('schluessel', 'klein')->value('id');
        $stufen->fortschreiben((int) $klein, '2026-06-01', ['bis_betrag' => '500.00'], kommentar: 'Beschluss (Test)');

        $this->assertSame('Kleinförderung', $stufen->fuer('300.00', '2026-03-02')->bezeichnung);
        $this->assertSame('Regelförderung', $stufen->fuer('300.01', '2026-03-02')->bezeichnung);
        $this->assertSame('Kleinförderung', $stufen->fuer('400.00', '2026-06-01')->bezeichnung, 'neue Fassung ab ihrem Datum');
        $this->assertSame('Regelförderung', $stufen->fuer('2000.00', '2026-03-02')->bezeichnung);
        $this->assertSame('Großförderung', $stufen->fuer('2000.01', '2026-03-02')->bezeichnung);

        // Frei definierbar: eine vierte Stufe dazwischen, und ohne oberste Stufe passt ein großer Betrag nicht
        $stufen->anlegen('2026-01-01', 'Mittlere Förderung', '1000.00', false, null, 6, 'Beschluss (Test)');
        $this->assertSame('Mittlere Förderung', $stufen->fuer('800.00', '2026-03-02')->bezeichnung);
        $stufen->beenden((int) DB::table('foerderstufe')->where('schluessel', 'gross')->value('id'), '2026-07-01', 'Beschluss (Test)');
        $this->expectExceptionMessage('keine Förderstufe');
        $stufen->fuer('5000.00', '2026-07-01');
    }

    #[Test]
    public function kleinfoerderung_entscheidet_eine_berechtigte_person_sofort(): void
    {
        $this->als(Rolle::Kasse);
        $id = $this->antrag('250.00');

        $beschluss = $this->kleinAllein($id);

        $this->assertSame(Antragsstatus::Bewilligt, $this->antraege->status($id));
        $this->assertSame(['eingereicht', 'in_vorpruefung', 'in_beratung', 'bewilligt'],
            DB::table('antrag_status')->where('antrag_id', $id)->orderBy('id')->pluck('status')->all(), 'Zwischenstände nachgetragen');
        $entscheidung = DB::table('antrag_entscheidung')->where('beschluss_id', $beschluss)->first();
        $this->assertNotNull($entscheidung);
        $this->assertSame('klein', DB::table('foerderstufe')->where('id', $entscheidung->foerderstufe_id)->value('schluessel'));
        $this->assertSame('2026-07-30', $entscheidung->frist_verwendungsnachweis, 'Ende des Vorhabens plus drei Monate');
        $this->assertSame('einzelentscheidung', DB::table('beschluss')->where('id', $beschluss)->value('verfahren'));
    }

    #[Test]
    public function einzelentscheidung_nur_mit_recht_bis_zur_grenze_und_nicht_vertagen(): void
    {
        $this->als(Rolle::Schriftfuehrung);
        $klein = $this->antrag('100.00');
        try {
            $this->kleinAllein($klein);
            $this->fail('ohne Recht „Kleinförderung entscheiden“');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Kleinförderung entscheiden', $e->getMessage());
        }

        $this->als(Rolle::Kasse);
        $gross = $this->antrag('1200.00');
        try {
            $this->kleinAllein($gross);
            $this->fail('über der Grenze entscheidet der Vorstand');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Regelförderung', $e->getMessage());
        }
        try {
            $this->kleinAllein($klein, 'vertagt');
            $this->fail('vertagen kann nur ein Gremium');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Vertagen', $e->getMessage());
        }

        $this->kleinAllein($klein, 'abgelehnt', 'Nicht im Satzungszweck.');
        $this->assertSame(Antragsstatus::Abgelehnt, $this->antraege->status($klein));
        $this->assertSame(Antragsstatus::Eingereicht, $this->antraege->status($gross));
    }

    #[Test]
    public function hoechstzahl_kleinfoerderungen_schuetzt_vor_stueckelung(): void
    {
        $this->als(Rolle::Kasse);
        foreach (range(1, 3) as $i) {
            $this->kleinAllein($this->antrag('90.00'));
        }
        $vierter = $this->antrag('90.00', inBeratung: true);

        $this->expectExceptionMessage('Jede weitere entscheidet der Vorstand');
        try {
            $this->kleinAllein($vierter);
        } finally {
            // Der Vorstand darf weiterhin entscheiden
            $this->antraege->entscheiden($vierter, 'bewilligt', $this->vorstand, '2026-03-10', 'sitzung');
            $this->assertSame(Antragsstatus::Bewilligt, $this->antraege->status($vierter));
        }
    }

    #[Test]
    public function foerdervolumen_begrenzt_die_bewilligungen_im_jahr(): void
    {
        $richtlinie = app(Foerderrichtlinie::class);
        $this->assertNull($richtlinie->verfuegbar('2026-03-10'), 'ohne Volumen keine Grenze');
        $this->festlegen('foerderung.jahresvolumen', '2026-01-01', '1000.00');

        $this->antraege->entscheiden($this->antrag('600.00', inBeratung: true), 'bewilligt', $this->vorstand, '2026-03-10', 'sitzung');
        $this->assertSame('400.00', $richtlinie->verfuegbar('2026-03-10'));

        try {
            $this->antraege->entscheiden($this->antrag('500.00', inBeratung: true), 'bewilligt', $this->vorstand, '2026-03-10', 'sitzung');
            $this->fail('Volumen überschritten');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('verfügbar 400,00 €', $e->getMessage());
        }

        $this->antraege->entscheiden($this->antrag('500.00', inBeratung: true), 'teilbewilligt', $this->vorstand, '2026-03-10', 'sitzung', betrag: '400.00');
        $this->assertSame('0.00', $richtlinie->verfuegbar('2026-03-10'));
        $this->assertSame('1000.00', $richtlinie->verfuegbar('2027-01-05'), 'neues Jahr, Vorjahreswert gilt weiter');
    }

    #[Test]
    public function oberflaeche_zeigt_foerdermittel_und_kleinfoerderung_ohne_beratung(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->festlegen('foerderung.jahresvolumen', '2026-01-01', '5000.00');
        $this->als(Rolle::Kasse);
        $id = $this->antrag('120.00');

        Livewire::test(Antragsliste::class)->assertSee('Fördermittel 2026: Volumen 5.000,00 €, bewilligt 0,00 €, ausgezahlt 0,00 €, verfügbar 5.000,00 €');
        Livewire::test(Antragsakte::class, ['antrag' => $id])
            ->assertActionVisible('entscheiden')
            ->assertActionEnabled('entscheiden')
            ->callAction('entscheiden', data: ['ergebnis' => 'bewilligt', 'gremium_id' => $this->vorstand, 'gefasst_am' => '2026-03-10'])
            ->assertHasNoActionErrors()
            ->assertSee('Kleinförderung');

        $this->assertSame(Antragsstatus::Bewilligt, $this->antraege->status($id));
        $this->assertSame('einzelentscheidung', DB::table('beschluss')->value('verfahren'));
    }

    #[Test]
    public function foerderstufen_in_der_oberflaeche_pflegen(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->als(Rolle::Vorsitz);

        Livewire::test(Foerderstufenliste::class)
            ->assertSee('Kleinförderung')->assertSee('ohne Grenze')
            ->callAction(TestAction::make('anlegen')->table(), data: [
                'ab' => '2026-04-01', 'bezeichnung' => 'Soforthilfe', 'bis_betrag' => '100', 'nachweis_frist_monate' => 1,
                'einzelentscheidung' => true, 'hoechstzahl_jahr' => 1,
            ])
            ->assertHasActionErrors(['kommentar' => 'required']);

        Livewire::test(Foerderstufenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), data: [
                'ab' => '2026-03-15', 'bezeichnung' => 'Soforthilfe', 'bis_betrag' => '100', 'nachweis_frist_monate' => 1,
                'einzelentscheidung' => true, 'hoechstzahl_jahr' => 1, 'kommentar' => 'Beschluss V-2026-009',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Soforthilfe');
        $this->assertSame('Soforthilfe', app(Foerderstufen::class)->fuer('80.00', '2026-03-20')->bezeichnung);
    }

    #[Test]
    public function kasse_sieht_foerderstufen_aendert_sie_aber_nicht(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->als(Rolle::Kasse);

        Livewire::test(Foerderstufenliste::class)->assertActionDisabled(TestAction::make('anlegen')->table());
    }
}

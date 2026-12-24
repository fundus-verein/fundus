<?php

declare(strict_types=1);

namespace Tests\Feature\Beitraege;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Kassenbuch\Geschaeftsjahre;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Beitrag direkt in der Partneransicht (5.12.2026): vereinbaren, ändern ab, beitragsfrei stellen mit gleich
 * anschließender Klärung des schon erhobenen Beitrags (Fachkonzept 7.2, 7.6) und Ausbuchen je Forderung (7.10).
 */
final class BeitragAmPartnerTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $art;

    private int $mitgliedsart;

    private int $kasse;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        Filament::setCurrentPanel('verwaltung');
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Partnerbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Partnermitglied', true, true);
        foreach (['beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich'], 'beitrag.faelligkeit_monate' => 11] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        }
        $antrag = $this->konto('Antrag');
        $this->aktiveRolle($this->mitZweitemFaktor($antrag), Rolle::Vorsitz);
        $umsetzung = $this->konto('Umsetzung');
        $this->aktiveRolle($this->mitZweitemFaktor($umsetzung), Rolle::Vorsitz);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($antrag->id, $this->art, $this->mitgliedsart, '2026-01-01', '10.22', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
        $this->kasse = $this->konto('Kasse')->id;
        app(Geschaeftsjahre::class)->anlegen(2026);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{partner: int, mitgliedschaft: int, vereinbarung: int|null} überweist 24 € im Jahr */
    private function mitglied(string $nachname, bool $mitVereinbarung = true): array
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Lea', 'nachname' => $nachname]);
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2026-01-01', $this->mitgliedsart);
        $vereinbarung = $mitVereinbarung ? app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $this->art, '2026-01-01', [
            'jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung',
        ]) : null;

        return ['partner' => $partner, 'mitgliedschaft' => $mitgliedschaft, 'vereinbarung' => $vereinbarung];
    }

    private function offen(int $mitgliedschaft): string
    {
        return (string) DB::scalar('select sum(s.offen)::text from forderung f join forderung_stand s on s.forderung_id = f.id where f.mitgliedschaft_id = ?', [$mitgliedschaft]);
    }

    #[Test]
    public function vereinbaren_und_aendern_direkt_am_partner(): void
    {
        $neu = $this->mitglied('Neu', mitVereinbarung: false);
        $this->anmelden(Rolle::Mitgliederverwaltung);

        Livewire::test(PartnerAnsicht::class, ['partner' => $neu['partner']])
            ->assertActionVisible(TestAction::make('beitragVereinbaren')->arguments(['mitgliedschaft' => $neu['mitgliedschaft'], 'beitragsart' => $this->art]))
            ->callAction(TestAction::make('beitragVereinbaren')->arguments(['mitgliedschaft' => $neu['mitgliedschaft'], 'beitragsart' => $this->art]),
                ['ab' => '2026-12-10', 'jahresbetrag' => '30,00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung', 'kommentar' => 'Aufnahmeantrag (Test)'])
            ->assertHasNoActionErrors();
        $id = (int) DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $neu['mitgliedschaft'])->value('id');
        $this->assertSame('30.00', app(Beitragsvereinbarungen::class)->am($id, '2026-12-10')?->jahresbetrag);

        Livewire::test(PartnerAnsicht::class, ['partner' => $neu['partner']])
            ->mountAction(TestAction::make('beitragAendern')->arguments(['vereinbarung' => $id]))
            ->assertSchemaStateSet(['jahresbetrag' => '30,00', 'zahlweise' => 'ueberweisung'])
            ->setActionData(['ab' => '2027-01-01', 'jahresbetrag' => '36,00', 'beitragsaenderung' => false])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertSee('36,00 € je Jahr');
        $this->assertSame('30.00', app(Beitragsvereinbarungen::class)->am($id, '2026-12-31')?->jahresbetrag);
        $this->assertSame('36.00', app(Beitragsvereinbarungen::class)->am($id, '2027-01-01')?->jahresbetrag);
    }

    #[Test]
    public function beitragsfrei_stellen_und_gleich_erstatten(): void
    {
        // Härtefall nach Rücklastschrift: Beitrag 2026 ist schon erhoben und offen
        $m = $this->mitglied('Hart');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $this->assertSame('24.00', $this->offen($m['mitgliedschaft']));
        $this->anmelden(Rolle::Mitgliederverwaltung, Rolle::Kasse);

        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->mountAction(TestAction::make('beitragsfrei')->arguments(['vereinbarung' => $m['vereinbarung']]))
            ->assertSchemaStateSet(['ab' => '2026-01-01'])
            ->setActionData(['befreiungsgrund' => 'Härtefall nach Rücklastschrift (Test)', 'kommentar' => 'Telefonat (Test)'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            // Gleich danach: Klärung des schon erhobenen Beitrags, vorbelegt mit Erstattung und dem Befreiungsgrund
            ->assertMountedActionModalSee('Beitrag 2026 schon erhoben')
            ->assertSchemaStateSet(['entscheidung' => 'erstattung', 'grund' => 'Härtefall nach Rücklastschrift (Test)'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Erstattung vermerkt');

        $this->assertSame('Härtefall nach Rücklastschrift (Test)', app(Beitragsvereinbarungen::class)->am((int) $m['vereinbarung'], '2026-06-01')?->befreiungsgrund);
        $this->assertSame('0.00', $this->offen($m['mitgliedschaft']));
    }

    #[Test]
    public function spaeter_klaeren_laesst_einen_knopf_an_der_beitragszeile(): void
    {
        $m = $this->mitglied('Spaet');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $this->anmelden(Rolle::Mitgliederverwaltung, Rolle::Kasse);

        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->callAction(TestAction::make('beitragsfrei')->arguments(['vereinbarung' => $m['vereinbarung']]),
                ['befreiungsgrund' => 'Ehrenmitglied (Test)', 'kommentar' => 'MV-Beschluss (Test)'])
            ->assertMountedActionModalSee('Beitrag 2026 schon erhoben')
            ->setActionData(['entscheidung' => 'spaeter'])
            ->callMountedAction();
        $this->assertSame('24.00', $this->offen($m['mitgliedschaft']));

        // Schon befreit: kein zweites „Beitragsfrei stellen“, aber „Beitrag 2026 klären …“
        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->assertSee('Beitrag 2026 klären')
            ->assertDontSee('Beitragsfrei stellen')
            ->callAction(TestAction::make('beitragsfall')->arguments(['mitgliedschaft' => $m['mitgliedschaft'], 'beitragsart' => $this->art, 'jahr' => 2026]),
                ['entscheidung' => 'verzicht', 'grund' => 'Beitrag 2026 bleibt (Test)'])
            ->assertNotified('Verzicht vermerkt')
            ->assertDontSee('Beitrag 2026 klären');
    }

    #[Test]
    public function ausbuchen_im_mitgliedskonto_ohne_mahnstufe(): void
    {
        $m = $this->mitglied('Aus');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $forderung = (int) DB::table('forderung')->where('mitgliedschaft_id', $m['mitgliedschaft'])->value('id');

        // Ohne Kassenrecht ausgegraut
        $this->anmelden(Rolle::Mitgliederverwaltung);
        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->assertActionDisabled(TestAction::make('forderungAusbuchen')->arguments(['forderung' => $forderung]));

        $this->anmelden(Rolle::Kasse);
        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->mountAction(TestAction::make('forderungAusbuchen')->arguments(['forderung' => $forderung]))
            ->assertMountedActionModalSee('offen 24,00')
            ->setActionData(['grund' => 'Härtefall (Test)'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Ausbuchung vermerkt')
            ->assertSee('Ausbuchung wartet auf Freigabe');
        $this->assertSame('wartet', DB::scalar('select ausbuchung from forderung_stand where forderung_id = ?', [$forderung]));
        $this->assertSame('Härtefall (Test)', DB::table('ausbuchung')->where('forderung_id', $forderung)->value('grund'));
    }
}

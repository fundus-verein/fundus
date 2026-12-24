<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\NachAustritt;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Mitglieder\Mitgliederliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliederauskunft;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\MitgliedschaftNichtMoeglich;
use App\Mitglieder\Status;
use App\Models\Mitgliedschaft;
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
 * Kündigen-Knopf und Mandatsende (23.11.2026): Beendigung beendet Beitrag und Mandat, Knöpfe ausgegraut mit Grund,
 * Tod ersetzt Kündigung, Kündigung zurücknehmen, „Bestätigung anders erledigt“, eine laufende Mitgliedschaft je Partner.
 */
final class KuendigungFolgenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $art;

    private int $mitgliedsart;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-23 10:00:00');
        Filament::setCurrentPanel('verwaltung');
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Folgenbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Folgenmitglied', true, true);
        $p = app(Vereinsparameter::class);
        foreach (['beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich'], 'mitgliedschaft.kuendigungsfrist_monate' => 0,
            'mitgliedschaft.kuendigungstermin' => 'geschaeftsjahresende'] as $schluessel => $wert) {
            $p->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Satzung (Test)', kommentar: 'Test', heute: '2020-01-01');
        }
        $antrag = $this->konto('Antrag');
        $this->aktiveRolle($this->mitZweitemFaktor($antrag), Rolle::Vorsitz);
        $umsetzung = $this->konto('Umsetzung');
        $this->aktiveRolle($this->mitZweitemFaktor($umsetzung), Rolle::Vorsitz);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($antrag->id, $this->art, $this->mitgliedsart, '2026-01-01', '10.22', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{partner: int, mitgliedschaft: int, vereinbarung: int, mandat: int} */
    private function mitglied(string $nachname, ?int $mandat = null): array
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Kim', 'nachname' => $nachname]);
        if ($mandat === null) {
            $konto = app(Bankverbindungen::class)->anlegen($partner, '2026-01-01', 'Kim '.$nachname, 'DE89370400440532013000');
            $mandat = app(Mandate::class)->erteilen($partner, $konto, '2026-01-01', 'Beitrittserklärung (Test)');
        }
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2026-01-01', $this->mitgliedsart);
        $vereinbarung = app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $this->art, '2026-01-01', [
            'jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandat,
        ]);

        return ['partner' => $partner, 'mitgliedschaft' => $mitgliedschaft, 'vereinbarung' => $vereinbarung, 'mandat' => $mandat];
    }

    private function anmelden(): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Mitgliederpflege'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung);
        $this->actingAs($user);
    }

    private function schritt(int $mitgliedschaft, string $schritt): TestAction
    {
        return TestAction::make('schritt')->arguments(['mitgliedschaft' => $mitgliedschaft, 'schritt' => $schritt]);
    }

    private function mandatsstatus(int $mandat, string $tag): ?string
    {
        return DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $mandat)->whereRaw('gueltig @> ?::date', [$tag])->value('status');
    }

    private function vereinbarungBis(int $vereinbarung): ?string
    {
        return DB::table('beitragsvereinbarung_zustand')->where('beitragsvereinbarung_id', $vereinbarung)->max(DB::raw('upper(gueltig)::text'));
    }

    #[Test]
    public function kuendigen_zum_gj_ende_beendet_beitrag_und_mandat_und_graut_die_knoepfe_aus(): void
    {
        $m = $this->mitglied('Kuendig');
        $this->anmelden();

        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->assertActionDisabled('mitgliedschaftAufnehmen')
            ->mountAction($this->schritt($m['mitgliedschaft'], 'kuendigen_gj'))
            ->assertMountedActionModalSee('MANDAT')
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame('2027-01-01', $this->vereinbarungBis($m['vereinbarung']));
        $this->assertSame('aktiv', $this->mandatsstatus($m['mandat'], '2026-12-31'));
        $this->assertSame('widerrufen', $this->mandatsstatus($m['mandat'], '2027-01-01'));
        $this->assertStringStartsWith('Mitgliedschaft beendet (Kündigung zum 31.12.2026)',
            (string) DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $m['mandat'])->where('status', 'widerrufen')->value('grund'));
        $this->assertSame([], array_values(array_filter(app(NachAustritt::class)->faelle(), fn (array $f): bool => $f['partner_id'] === $m['partner'])));

        // Danach: beide Kündigen-Knöpfe ausgegraut mit Grund, „zurücknehmen“ und „anders erledigt“ angeboten
        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->assertActionDisabled($this->schritt($m['mitgliedschaft'], 'kuendigen_gj'))
            ->assertActionDisabled($this->schritt($m['mitgliedschaft'], 'kuendigen'))
            ->assertSee('Schon gekündigt: Mitglied bis einschließlich 31.12.2026. Ein anderes Datum: erst „Kündigung zurücknehmen“.')
            ->assertSee('Kündigung zurücknehmen')
            ->assertSeeHtml('zuruecknehmen')
            ->assertSee('Bestätigung anders erledigt')
            ->assertActionDisabled('mitgliedschaftAufnehmen');
    }

    #[Test]
    public function ohne_haekchen_bleiben_beitrag_und_mandat(): void
    {
        $ohne = $this->mitglied('Drei');
        app(Mitgliederverwaltung::class)->kuendigen($ohne['mitgliedschaft'], '2026-11-23');
        $this->assertNull($this->vereinbarungBis($ohne['vereinbarung']));
        $this->assertSame('aktiv', $this->mandatsstatus($ohne['mandat'], '2027-01-01'));
        // … und die Prüfliste schlägt beides vor
        $this->assertSame(['vereinbarung', 'mandat'], array_column(array_values(array_filter(app(NachAustritt::class)->faelle(),
            fn (array $f): bool => $f['mitgliedschaft_id'] === $ohne['mitgliedschaft'])), 'art'));
    }

    #[Test]
    public function tod_nach_der_kuendigung_ersetzt_sie(): void
    {
        $m = $this->mitglied('Tod');
        $v = app(Mitgliederverwaltung::class);
        $v->kuendigen($m['mitgliedschaft'], '2026-11-01');
        $v->verstorben($m['mitgliedschaft'], '2026-11-20', kommentar: 'Mitteilung der Familie (Test)', folgenErledigen: true);

        $zeilen = DB::table('mitgliedschaft_status')->where('mitgliedschaft_id', $m['mitgliedschaft'])->orderByRaw('lower(gueltig)')->get(['status', 'beendigungsgrund']);
        $this->assertSame([['aktiv', null], ['beendet', 'tod']], $zeilen->map(fn (\stdClass $z): array => [$z->status, $z->beendigungsgrund])->all());
        $this->assertSame('widerrufen', $this->mandatsstatus($m['mandat'], '2026-11-21'));
        $this->assertSame('2026-11-21', $this->vereinbarungBis($m['vereinbarung']));
    }

    #[Test]
    public function kuendigung_zuruecknehmen_stellt_alles_wieder_her(): void
    {
        $m = $this->mitglied('Zurueck');
        $this->anmelden();
        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->callAction($this->schritt($m['mitgliedschaft'], 'kuendigen_gj'))->assertHasNoActionErrors();

        // Begründung ist Pflicht
        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->callAction($this->schritt($m['mitgliedschaft'], 'zuruecknehmen'))
            ->assertHasActionErrors(['kommentar' => 'required']);
        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->callAction($this->schritt($m['mitgliedschaft'], 'zuruecknehmen'), ['kommentar' => 'Mitglied bleibt doch (Test)'])
            ->assertHasNoActionErrors();

        $auskunft = app(Mitgliederauskunft::class);
        $this->assertSame(Status::Aktiv, $auskunft->statusAm($m['mitgliedschaft'], '2027-06-01'));
        $this->assertCount(1, $auskunft->statusverlauf($m['mitgliedschaft']));
        $this->assertNull(DB::table('mitgliedschaft_mitgliedsart')->where('mitgliedschaft_id', $m['mitgliedschaft'])->max(DB::raw('upper(gueltig)::text')));
        $this->assertNull($this->vereinbarungBis($m['vereinbarung']));
        $this->assertSame('aktiv', $this->mandatsstatus($m['mandat'], '2027-06-01'));
        $this->assertNull(app(Mitgliederverwaltung::class)->kuendigung($m['mitgliedschaft']));

        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->assertActionEnabled($this->schritt($m['mitgliedschaft'], 'kuendigen_gj'))
            // Der Knopf ist weg; der Vorgang „Kündigung zurücknehmen“ steht dafür im Reiter „Änderungen“ (8.12.2026)
            ->assertDontSeeHtml('zuruecknehmen');

        $this->expectException(MitgliedschaftNichtMoeglich::class);
        app(Mitgliederverwaltung::class)->kuendigungZuruecknehmen($m['mitgliedschaft'], 'noch einmal');
    }

    #[Test]
    public function beendete_mitgliedschaft_graut_die_kuendigen_knoepfe_aus_und_erlaubt_eine_neue(): void
    {
        $m = $this->mitglied('Beendet');
        app(Mitgliederverwaltung::class)->verstorben($m['mitgliedschaft'], '2026-10-31', kommentar: 'Nachgetragen (Test)');
        $this->anmelden();
        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->assertActionDisabled($this->schritt($m['mitgliedschaft'], 'kuendigen_gj'))
            ->assertSee('Die Mitgliedschaft ist heute beendet.')
            ->assertActionEnabled('mitgliedschaftAufnehmen');
    }

    #[Test]
    public function bestaetigung_anders_erledigt_einzeln_und_als_sammelaktion(): void
    {
        $a = $this->mitglied('Erste');
        $b = $this->mitglied('Zweite');
        $c = $this->mitglied('Dritte');
        $v = app(Mitgliederverwaltung::class);
        foreach ([$a, $b, $c] as $m) {
            $v->kuendigen($m['mitgliedschaft'], '2026-11-01');
        }
        $this->anmelden();
        $offen = fn (): int => array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel')['Kündigung ohne Bestätigung']['anzahl'];
        $this->assertSame(3, $offen());

        Livewire::test(PartnerAnsicht::class, ['partner' => $a['partner']])
            ->callAction($this->schritt($a['mitgliedschaft'], 'bestaetigt'), ['weg' => 'persoenlich', 'am' => '2026-11-02'])
            ->assertHasNoActionErrors();
        $this->assertSame(2, $offen());
        Livewire::test(PartnerAnsicht::class, ['partner' => $a['partner']])
            ->assertActionDisabled($this->schritt($a['mitgliedschaft'], 'bestaetigt'))
            ->assertSee('Schon vermerkt: persönlich am 02.11.2026.');

        // Sammelaktion: Markierte mit Vermerk oder ohne Kündigung bleiben, wie sie sind
        $ohneKuendigung = $this->mitglied('Vierte');
        $ids = Mitgliedschaft::zumStichtag('2026-11-23')->whereIn('mitgliedschaft.id', [$a['mitgliedschaft'], $b['mitgliedschaft'], $c['mitgliedschaft'], $ohneKuendigung['mitgliedschaft']])
            ->pluck('mitgliedschaft.id')->all();
        Livewire::test(Mitgliederliste::class)
            ->selectTableRecords($ids)
            ->callAction(TestAction::make('bestaetigungAndersErledigt')->table()->bulk(), ['weg' => 'altsystem', 'am' => '2026-11-23'])
            ->assertNotified('2 Kündigungen vermerkt');
        $this->assertSame(0, $offen());
        $this->assertSame(3, DB::table('kuendigungsbestaetigung_vermerk')->count());

        // Nach Rücknahme und neuer Kündigung ist die neue wieder offen
        $v->kuendigungZuruecknehmen($b['mitgliedschaft'], 'Irrtum (Test)');
        Carbon::setTestNow('2026-11-24 10:00:00');
        $v->kuendigen($b['mitgliedschaft'], '2026-11-24');
        $this->assertSame(1, $offen());
    }
}

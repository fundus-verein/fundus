<?php

declare(strict_types=1);

namespace Tests\Feature\Lastschrift;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Kommunikation\Ausgang;
use App\Kommunikation\Mustertexte;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Lastschrift\Mandatsbestaetigungen;
use App\Lastschrift\Vorabankuendigungen;
use App\Mitglieder\Aufnahme;
use App\Mitglieder\Mitgliedsarten;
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
 * Mandatsbestätigung beim Erfassen in der Partneransicht und Stand der Vorabankündigung je Mandat (21.11.2026;
 * Fachkonzept 8.2, 8.3 Schritt 4). Erfundene Testdaten, IBAN sind bekannte Beispielnummern.
 */
final class MandatsbestaetigungTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $art;

    private int $mitgliedsart;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-18 10:00:00');
        Filament::setCurrentPanel('verwaltung');
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Testmitglied', true, true);
        foreach ([
            'beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich'], 'beitrag.faelligkeit_monate' => 11,
            'lastschrift.glaeubiger_id' => 'DE98ZZZ09999999999', 'lastschrift.name_bei_bank' => 'Testverein Förderverein e. V.',
        ] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        }
        $antrag = $this->mitZweitemFaktor($this->konto('Antrag'));
        $this->aktiveRolle($antrag, Rolle::Vorsitz);
        $umsetzung = $this->mitZweitemFaktor($this->konto('Umsetzung'));
        $this->aktiveRolle($umsetzung, Rolle::Vorsitz);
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

    private function vorlagenAnlegen(): void
    {
        $this->anmelden(Rolle::Vorsitz);
        app(Mustertexte::class)->uebernehmen(['mandat_bestaetigung', 'mandat_bestaetigung'], '2026-01-01');
    }

    /**
     * Mitglied mit Jahresbeitrag 24 € per Lastschrift, aber (noch) ohne Mandat, und mit Konto.
     *
     * @return array{partner: int, vereinbarung: int, konto: int}
     */
    private function mitgliedOhneMandat(): array
    {
        $kasse = $this->konto('Kasse')->id;
        $e = app(Aufnahme::class)->aufnehmen($kasse, [
            'name' => ['anrede' => 'Frau', 'vorname' => 'Mira', 'nachname' => 'Mandatsbestand'], 'email' => 'mira@example.org',
            'ab' => '2026-01-01', 'mitgliedsart_id' => $this->mitgliedsart, 'beitragsart_id' => $this->art,
            'jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift',
        ]);
        $konto = app(Bankverbindungen::class)->anlegen($e['partner_id'], '2026-11-01', null, 'DE89370400440532013000');
        $vereinbarung = (int) DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $e['mitgliedschaft_id'])->value('id');

        return ['partner' => $e['partner_id'], 'vereinbarung' => $vereinbarung, 'konto' => $konto];
    }

    #[Test]
    public function erfassen_mit_bestaetigung_legt_sie_in_den_ausgang(): void
    {
        $this->vorlagenAnlegen();
        ['partner' => $partner, 'konto' => $konto] = $this->mitgliedOhneMandat();
        $this->anmelden(Rolle::Kasse);

        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->mountAction('mandatErteilen')->assertActionDataSet(['bestaetigen' => true])->unmountAction()
            ->callAction('mandatErteilen', ['erteilt_am' => '2026-11-18', 'bankverbindung' => $konto, 'zweck' => 'beitrag',
                'mandatsart' => 'wiederkehrend', 'erteilungsweg' => 'papier', 'fassung' => 'Beitrittserklärung (Test)', 'bestaetigen' => true])
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');

        $mandat = (int) DB::table('sepa_mandat')->where('partner_id', $partner)->value('id');
        $nachricht = DB::table('nachricht')->where('partner_id', $partner)->where('zweck', Mandatsbestaetigungen::ZWECK)->first();
        $this->assertNotNull($nachricht);
        $this->assertTrue(DB::table('nachricht_ausgang')->where('nachricht_id', $nachricht->id)->exists());
        $this->assertStringContainsString('DE89 **** 3000 (Mira Mandatsbestand)', (string) $nachricht->inhalt_text);
        $this->assertStringContainsString('Gläubiger-ID des Vereins: DE98ZZZ09999999999', (string) $nachricht->inhalt_text);
        // Noch zahlt keine Vereinbarung über das Mandat: keine Dauerankündigung, der Lauf kündigt an
        $this->assertStringContainsString('Vor dem ersten Einzug erhalten Sie', (string) $nachricht->inhalt_text);
        $this->assertFalse(DB::table('vorabankuendigung')->where('sepa_mandat_id', $mandat)->exists());
    }

    #[Test]
    public function nachtraegliche_bestaetigung_gilt_als_dauerankuendigung_und_die_partneransicht_zeigt_den_stand(): void
    {
        $this->vorlagenAnlegen();
        ['partner' => $partner, 'vereinbarung' => $vereinbarung, 'konto' => $konto] = $this->mitgliedOhneMandat();
        $kasse = $this->konto('Kasse')->id;
        $mandat = app(Mandate::class)->erteilen($partner, $konto, '2026-11-18', 'Beitrittserklärung (Test)');
        app(Beitragsvereinbarungen::class)->aendern($vereinbarung, '2026-11-18', ['sepa_mandat_id' => $mandat]);

        // Vor der Bestätigung: Einzug am 01.12.2026 braucht die erste Ankündigung
        $stand = app(Vorabankuendigungen::class)->standFuerMandat($mandat, '2026-11-18');
        $this->assertSame(['2026-12-01', '24.00', 'erste Ankündigung'], [$stand['naechster_termin'], $stand['betrag'], $stand['hinweis']]);

        $this->anmelden(Rolle::Kasse);
        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->assertSee('muss neu angekündigt werden: erste Ankündigung')
            ->callAction(TestAction::make('mandatBestaetigen')->arguments(['schluessel' => $mandat]))
            ->assertHasNoActionErrors();

        // 01.12.2026 ist mit 14 Tagen Vorlauf nicht mehr zu schaffen: Dauerankündigung ab 01.12.2027
        $v = DB::table('vorabankuendigung')->where('sepa_mandat_id', $mandat)->first();
        $this->assertNotNull($v);
        $this->assertSame([null, 'dauer', '24.00', '2027-12-01'], [$v->lastschriftlauf_id, $v->art, $v->betrag, $v->termin]);
        $this->assertStringContainsString('jährlich am 01.12., erstmals am 01.12.2027', (string) DB::table('nachricht')->where('id', $v->nachricht_id)->value('inhalt_text'));

        // Liegt noch im Ausgang: zählt erst nach der Freigabe
        $stand = app(Vorabankuendigungen::class)->standFuerMandat($mandat, '2027-11-01');
        $this->assertTrue($stand['im_ausgang']);
        $this->assertSame('erste Ankündigung', $stand['hinweis']);
        app(Ausgang::class)->freigeben((int) auth()->id(), [(int) $v->nachricht_id]);
        $stand = app(Vorabankuendigungen::class)->standFuerMandat($mandat, '2027-11-01');
        $this->assertSame([false, null], [$stand['im_ausgang'], $stand['hinweis']]);

        Carbon::setTestNow('2027-11-01 10:00:00');
        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->assertSee('Dauerankündigung vom 18.11.2026 per E-Mail')
            ->assertSee('deckt den Einzug am 01.12.2027 ab');

        // Höherer Beitrag ab 2027: der nächste Einzug muss neu angekündigt werden
        app(Beitragsvereinbarungen::class)->aendern($vereinbarung, '2027-01-01', ['jahresbetrag' => '30.00'], kommentar: 'Rückwirkend erhöht (Test)');
        $this->assertSame('Betrag geändert (bisher 24,00 €)', app(Vorabankuendigungen::class)->standFuerMandat($mandat, '2027-11-01')['hinweis']);
    }

    #[Test]
    public function im_altsystem_genutztes_mandat_gilt_als_dauerhaft_angekuendigt(): void
    {
        ['partner' => $partner, 'vereinbarung' => $vereinbarung] = $this->mitgliedOhneMandat();
        $konto = app(Bankverbindungen::class)->anlegen($partner, '2020-01-01', null, 'DE02120300000000202051');
        $mandat = app(Mandate::class)->erteilen($partner, $konto, '2020-01-01', 'Altsystem (Test)', uebernahmeGenutzt: true, uebernahmeLetzteNutzung: '2025-12-01', bisherigeReferenz: 'ALT-0815');
        app(Beitragsvereinbarungen::class)->aendern($vereinbarung, '2026-01-01', ['sepa_mandat_id' => $mandat], kommentar: 'Mandat aus dem Altsystem (Test)');

        // Keine Ankündigung aus Fundus, aber die Dauerankündigung des Altsystems deckt den Einzug am 01.12.2026
        $stand = app(Vorabankuendigungen::class)->standFuerMandat($mandat, '2026-11-18');
        $this->assertSame([null, null, '24.00'], [$stand['letzte'], $stand['hinweis'], $stand['altsystem']['betrag'] ?? null]);
        $this->anmelden(Rolle::Kasse);
        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->assertSee('24,00 € jährlich, Dauerankündigung aus dem Altsystem')
            ->assertSee('deckt den Einzug am 01.12.2026 ab')
            ->assertSee('bisher ALT-0815');

        // Erhöhung im laufenden Jahr wirkt im Beitragslauf erst im nächsten (7.2): kein Hinweis für den Einzug 2026
        app(Beitragsvereinbarungen::class)->aendern($vereinbarung, '2026-06-01', ['jahresbetrag' => '30.00'], kommentar: 'Erhöht (Test)');
        $this->assertNull(app(Vorabankuendigungen::class)->standFuerMandat($mandat, '2026-11-18')['hinweis']);

        // Für den Einzug 2027 gilt der höhere Betrag: neu ankündigen, mit dem Betrag aus dem Altsystem als bisher
        $this->assertSame('Betrag geändert (bisher 24,00 €)', app(Vorabankuendigungen::class)->standFuerMandat($mandat, '2026-12-02')['hinweis']);

        // Ein Mandat mit neuer Referenz (nie genutzt) zählt nicht
        $neu = app(Mandate::class)->erteilen($partner, $konto, '2020-01-01', 'Altsystem (Test)', uebernahmeGenutzt: false);
        $this->assertNull(app(Vorabankuendigungen::class)->altsystem($neu));
    }

    #[Test]
    public function ohne_vorlage_ist_das_haekchen_ausgegraut(): void
    {
        ['partner' => $partner] = $this->mitgliedOhneMandat();
        $this->anmelden(Rolle::Kasse);
        $this->assertNotNull(app(Mandatsbestaetigungen::class)->nichtMoeglich('2026-11-18'));
        Livewire::test(PartnerAnsicht::class, ['partner' => $partner])
            ->mountAction('mandatErteilen')->assertActionDataSet(['bestaetigen' => false]);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Beitraege;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragsvereinbarungsliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Mitgliedschaft;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Beitragsvereinbarung je Mitgliedschaft (Fachkonzept 5.4.3, 7.2, 7.3) */
final class BeitragsvereinbarungenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Beitragsvereinbarungen $vereinbarungen;

    private int $art;

    private int $mitgliedschaft;

    protected function setUp(): void
    {
        parent::setUp();

        // Uhr festhalten: Die Tests arbeiten mit festen Daten rund um den 1.1.2027. Ohne feste Uhr werden sie rot,
        // sobald diese mehr als 30 Tage zurückliegen (Begründungspflicht bei Rückwirkung, Fachkonzept 3.8).
        $this->travelTo('2026-12-15 10:00');
        $this->vereinbarungen = app(Beitragsvereinbarungen::class);
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Testmitglied', true, true);
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Lina', 'nachname' => 'Beitragstest']);
        $this->mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2026-01-01', $mitgliedsart);

        // Mindestbeitrag 10,22 € ab 2026, 12,00 € ab 2028 (Vier-Augen: beantragen und umsetzen)
        $saetze = app(Beitragssaetze::class);
        [$a, $b] = array_map(function (string $name): int {
            $user = $this->mitZweitemFaktor($this->konto($name));
            $this->aktiveRolle($user, Rolle::Vorsitz);

            return $user->id;
        }, ['Antrag', 'Umsetzung']);
        foreach ([['2026-01-01', '10.22', '24.00'], ['2028-01-01', '12.00', null]] as [$ab, $mindest, $vorschlag]) {
            if ($saetze->festlegen($a, $this->art, $mitgliedsart, $ab, $mindest, $vorschlag, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
                $saetze->umsetzen($b, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
            }
        }
    }

    private function parameter(string $schluessel, mixed $wert): void
    {
        app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Satzung (Test)', kommentar: 'Test', heute: '2020-01-01');
    }

    private function fehler(callable $aufruf): string
    {
        try {
            $aufruf();
        } catch (\DomainException $e) {
            return $e->getMessage();
        }
        $this->fail('Regel nicht gegriffen');
    }

    #[Test]
    public function verfallenes_oder_gesperrtes_mandat_bietet_neues_mandat_erbitten(): void
    {
        // Abkürzung A10: Link in die Partneransicht des Zahlers, dort öffnet sich der Dialog
        $this->anmelden(Rolle::Kasse);
        $partner = (int) DB::table('mitgliedschaft')->where('id', $this->mitgliedschaft)->value('partner_id');
        $konto = app(Bankverbindungen::class)->anlegen($partner, '2020-01-01', 'Lina Beitragstest', 'DE89370400440532013000');
        $mandat = app(Mandate::class)->erteilen($partner, $konto, '2020-01-01', 'Beitrittserklärung (Test)');
        $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-01-01', ['rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandat]);
        $zeile = fn (): Mitgliedschaft => Mitgliedschaft::query()->findOrFail($this->mitgliedschaft);
        $aktion = fn (): TestAction => TestAction::make('mandatErbitten')->table($zeile());

        Livewire::test(Beitragsvereinbarungsliste::class, ['beitragsart' => $this->art])->assertActionHidden($aktion());
        app(Mandate::class)->sperren($mandat, now()->toDateString(), 'Rücklastschrift (Test)');
        Livewire::test(Beitragsvereinbarungsliste::class, ['beitragsart' => $this->art])
            ->assertActionVisible($aktion())
            // Ohne Vorlage kein Dialog: nur die Partneransicht
            ->assertActionHasUrl($aktion(), PartnerAnsicht::getUrl(['partner' => $partner]));
    }

    #[Test]
    public function freies_modell_eigener_betrag_ab_mindestbeitrag(): void
    {
        $this->parameter('beitrag.modell', 'frei');
        $this->assertSame(['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'modell' => 'frei'],
            $this->vereinbarungen->vorschlag($this->mitgliedschaft, $this->art, '2026-01-01'));

        $this->assertStringContainsString('unter dem Mindestbeitrag von 10,22 €', $this->fehler(fn () => $this->vereinbarungen->vereinbaren(
            $this->mitgliedschaft, $this->art, '2026-01-01', ['jahresbetrag' => '10.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift'])));
        $this->assertStringContainsString('wählt das Mitglied seinen Jahresbetrag', $this->fehler(fn () => $this->vereinbarungen->vereinbaren(
            $this->mitgliedschaft, $this->art, '2026-01-01', ['rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift'])));

        $id = $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-01-01',
            ['jahresbetrag' => '60', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift']);
        $this->assertSame('60.00', $this->vereinbarungen->jahresbetragAm($id, '2026-06-30'));

        // Steigt der Mindestbeitrag später darüber, bleibt die Vereinbarung (meldet der Beitragslauf, I28)
        $this->vereinbarungen->aendern($id, '2027-01-01', ['jahresbetrag' => '11.00']);
        $this->assertSame('11.00', $this->vereinbarungen->jahresbetragAm($id, '2028-06-30'));
        // eine neue Änderung ab 2028 muss aber den neuen Mindestbeitrag einhalten
        $this->assertStringContainsString('12,00 €', $this->fehler(fn () => $this->vereinbarungen->aendern($id, '2028-01-01', ['zahlweise' => 'ueberweisung'])));

        // Nur eine Vereinbarung je Mitgliedschaft und Beitragsart
        $this->assertStringContainsString('schon eine Vereinbarung', $this->fehler(fn () => $this->vereinbarungen->vereinbaren(
            $this->mitgliedschaft, $this->art, '2026-01-01', ['jahresbetrag' => '30.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'bar'])));
    }

    #[Test]
    public function festes_modell_betrag_kommt_aus_dem_beitragssatz(): void
    {
        $this->parameter('beitrag.modell', 'fest');
        $this->assertStringContainsString('festen Beitragsmodell', $this->fehler(fn () => $this->vereinbarungen->vereinbaren(
            $this->mitgliedschaft, $this->art, '2026-01-01', ['jahresbetrag' => '30.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung'])));

        $id = $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-01-01', ['rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        // Der Betrag folgt dem Beitragssatz, ohne dass die Vereinbarung fortgeschrieben wird
        $this->assertSame('10.22', $this->vereinbarungen->jahresbetragAm($id, '2027-12-31'));
        $this->assertSame('12.00', $this->vereinbarungen->jahresbetragAm($id, '2028-01-01'));
    }

    #[Test]
    public function nur_erlaubte_rhythmen(): void
    {
        $this->parameter('beitrag.modell', 'fest');
        $zustand = ['rhythmus' => 'monatlich', 'zahlweise' => 'lastschrift'];
        $this->assertStringContainsString('Erlaubt: jährlich', $this->fehler(fn () => $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-01-01', $zustand)));

        $this->parameter('beitrag.rhythmen', ['jaehrlich', 'monatlich']);
        $id = $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-01-01', $zustand);
        $this->assertSame('monatlich', $this->vereinbarungen->am($id, '2026-01-01')?->rhythmus);
    }

    #[Test]
    public function befreiung_mit_grund_und_zurueck(): void
    {
        $this->parameter('beitrag.modell', 'fest');
        $id = $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-01-01', ['rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift']);
        $this->assertSame('lastschrift', $this->vereinbarungen->am($id, '2026-01-01')?->zahlweise);

        $this->vereinbarungen->befreien($id, '2027-01-01', 'Ehrenmitglied laut MV-Beschluss 2026-11');
        $befreit = $this->vereinbarungen->am($id, '2027-01-01');
        $this->assertSame(['Ehrenmitglied laut MV-Beschluss 2026-11', null, null],
            [$befreit?->befreiungsgrund, $befreit?->rhythmus, $befreit?->zahlweise]);
        $this->assertNull($this->vereinbarungen->jahresbetragAm($id, '2027-01-01'));
        $this->assertSame('10.22', $this->vereinbarungen->jahresbetragAm($id, '2026-12-31'), 'Verlauf bleibt');

        // Befreiung aufheben: Grund leer, Zahlangaben wieder nötig
        $this->assertStringContainsString('Rhythmus', $this->fehler(fn () => $this->vereinbarungen->aendern($id, '2028-01-01', ['befreiungsgrund' => null])));
        $this->vereinbarungen->aendern($id, '2028-01-01', ['befreiungsgrund' => null, 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        $this->assertSame('12.00', $this->vereinbarungen->jahresbetragAm($id, '2028-01-01'));
    }

    #[Test]
    public function nur_innerhalb_einer_laufenden_mitgliedschaft(): void
    {
        $this->parameter('beitrag.modell', 'fest');
        $zustand = ['rhythmus' => 'jaehrlich', 'zahlweise' => 'bar'];
        $this->assertStringContainsString('läuft am 31.12.2025 nicht', $this->fehler(fn () => $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2025-12-31', $zustand)));

        // Austritt so, wie die Satzung ihn ergibt (Kündigungsfrist und -termin sind Vereinsparameter)
        $beendetAb = app(Mitgliederverwaltung::class)->kuendigen($this->mitgliedschaft, '2026-10-01');
        $this->assertStringContainsString('Status beendet', $this->fehler(fn () => $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, $beendetAb, $zustand)));
    }

    #[Test]
    public function datenbank_erzwingt_zahlend_oder_befreit(): void
    {
        $this->parameter('beitrag.modell', 'fest');
        $id = $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-01-01', ['rhythmus' => 'jaehrlich', 'zahlweise' => 'bar']);

        // Am Dienst vorbei: Befreiung mit Zahlweise widerspricht sich
        $this->expectException(QueryException::class);
        DB::table('beitragsvereinbarung_zustand')->where('beitragsvereinbarung_id', $id)->update(['befreiungsgrund' => 'Härtefall']);
    }

    #[Test]
    public function in_der_oberflaeche_vereinbaren_aendern_und_befreien(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->parameter('beitrag.modell', 'frei');
        $this->anmelden(Rolle::Schriftfuehrung);
        $zeile = fn (): Mitgliedschaft => Mitgliedschaft::query()->findOrFail($this->mitgliedschaft);

        Livewire::test(Beitragsvereinbarungsliste::class, ['beitragsart' => $this->art])
            ->assertCanSeeTableRecords([$zeile()])
            ->assertSeeHtml('href="'.e(PartnerAnsicht::getUrl(['partner' => (int) $zeile()->partner_id])).'"')
            ->assertSee('keine Vereinbarung')
            ->mountAction(TestAction::make('vereinbaren')->table($zeile()))
            ->assertSchemaStateSet(['jahresbetrag' => '24,00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift'])
            ->setActionData(['ab' => '2026-01-01', 'jahresbetrag' => '5,00'])
            ->callMountedAction()
            ->assertNotified('Nicht möglich')
            ->setActionData(['jahresbetrag' => '36,00'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');

        $id = (int) DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $this->mitgliedschaft)->value('id');
        $this->assertSame('36.00', $this->vereinbarungen->jahresbetragAm($id, '2026-01-01'));

        $ab = now()->addYear()->startOfYear()->toDateString();
        Livewire::test(Beitragsvereinbarungsliste::class, ['beitragsart' => $this->art])
            ->callAction(TestAction::make('aendern')->table($zeile()), ['ab' => $ab, 'befreiungsgrund' => 'Härtefall, Vorstandsbeschluss (Test)'])
            ->assertHasNoActionErrors()
            ->assertNotified('Gespeichert');
        $this->assertNull($this->vereinbarungen->jahresbetragAm($id, $ab));
        $this->assertSame('36.00', $this->vereinbarungen->jahresbetragAm($id, '2026-01-01'));

        // Ansehen ja, ändern nein: Die Kasse hat „Mitgliederliste sehen“, aber nicht „Mitglied anlegen/ändern“
        $this->anmelden(Rolle::Kasse);
        Livewire::test(Beitragsvereinbarungsliste::class, ['beitragsart' => $this->art])
            ->assertActionDisabled(TestAction::make('aendern')->table($zeile()))
            ->assertActionVisible(TestAction::make('verlauf')->table($zeile()));
    }

    #[Test]
    public function lastschrift_ueber_ein_mandat_des_mitglieds(): void
    {
        $bank = app(Bankverbindungen::class);
        $mandate = app(Mandate::class);
        $mitglied = (int) DB::table('mitgliedschaft')->where('id', $this->mitgliedschaft)->value('partner_id');
        $oma = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Greta', 'nachname' => 'Beitragstest']);
        $eigenes = $mandate->erteilen($mitglied, $bank->anlegen($mitglied, '2026-01-01', 'Lina Beitragstest', 'DE89370400440532013000'), '2026-01-15', 'Test');
        $omaKonto = $bank->anlegen($oma, '2026-01-01', 'Greta Beitragstest', 'DE02120300000000202051');
        $omas = $mandate->erteilen($oma, $omaKonto, '2026-01-01', 'Test');
        $spende = $mandate->erteilen($mitglied, (int) DB::table('bankverbindung')->where('partner_id', $mitglied)->value('id'), '2026-01-15', 'Test', zweck: 'dauerspende');
        $db = function (callable $aufruf): string {
            try {
                DB::transaction(fn () => $aufruf());
            } catch (QueryException $e) {
                return $e->getMessage();
            }
            $this->fail('Regel nicht gegriffen');
        };
        $zustand = ['rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift'];

        // Mandat erst nach Beginn erteilt, fremdes Mandat, Mandat für Spenden: lehnt die Datenbank ab
        $this->assertStringContainsString('erst am 15.01.2026', $db(fn () => $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-01-01', $zustand + ['sepa_mandat_id' => $eigenes])));
        $this->assertStringContainsString('nicht dem Mitglied', $db(fn () => $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-02-01', $zustand + ['sepa_mandat_id' => $omas])));
        $this->assertStringContainsString('nicht für Mitgliedsbeiträge', $db(fn () => $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-02-01', $zustand + ['sepa_mandat_id' => $spende])));

        $id = $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-02-01', $zustand + ['sepa_mandat_id' => $eigenes]);
        $this->assertSame($eigenes, (int) $this->vereinbarungen->am($id, '2026-02-01')?->sepa_mandat_id);

        // Oma übernimmt das Konto ab Juli: Sie steht nur als Kontoinhaber (Text) an der Bankverbindung; Mandat und Vereinbarung bleiben
        $konto = (int) DB::table('bankverbindung')->where('partner_id', $mitglied)->value('id');
        $bank->aendern($konto, '2026-07-01', ['kontoinhaber' => 'Greta Beitragstest'], kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->assertSame('Greta Beitragstest', $bank->am($konto, '2026-07-01')?->kontoinhaber);
        $this->assertSame($eigenes, (int) $this->vereinbarungen->am($id, '2026-08-01')?->sepa_mandat_id);

        // Überweisung braucht kein Mandat
        $this->vereinbarungen->aendern($id, '2027-01-01', ['zahlweise' => 'ueberweisung']);
        $this->assertNull($this->vereinbarungen->am($id, '2027-01-01')?->sepa_mandat_id);
        $this->assertStringContainsString('beitragsvereinbarung_mandat_nur_bei_lastschrift', $db(
            fn () => DB::table('beitragsvereinbarung_zustand')->where('beitragsvereinbarung_id', $id)->whereRaw('lower(gueltig) = ?', ['2027-01-01'])->update(['sepa_mandat_id' => $eigenes])));

        // Auswahl im Formular: nur Beitragsmandate des Mitglieds
        $this->assertSame([$eigenes], array_keys($mandate->zurAuswahl($mitglied, '2026-02-01')));
    }

    #[Test]
    public function partneransicht_zeigt_beitraege_mit_dialogen_am_partner(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->parameter('beitrag.modell', 'frei');
        $this->anmelden(Rolle::Schriftfuehrung);
        $mitglied = (int) DB::table('mitgliedschaft')->where('id', $this->mitgliedschaft)->value('partner_id');
        $oma = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Erna', 'nachname' => 'Zahlerin']);

        // Noch keine Vereinbarung: Hinweis im Überblick und „Vereinbaren“ gleich am Partner (5.12.2026)
        Livewire::test(PartnerAnsicht::class, ['partner' => $mitglied, 'reiter' => 'beitraege'])
            ->assertSet('reiter', 'uebersicht')   // früherer Reiter aus alten Links öffnet die Übersicht
            ->assertSee('keine Vereinbarung')
            ->assertActionVisible(TestAction::make('beitragVereinbaren')->arguments(['mitgliedschaft' => $this->mitgliedschaft, 'beitragsart' => $this->art]))
            ->assertDontSee('tableAction=vereinbaren', false);

        $this->vereinbarungen->vereinbaren($this->mitgliedschaft, $this->art, '2026-01-01',
            ['jahresbetrag' => '36.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);

        $vereinbarung = (int) DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $this->mitgliedschaft)->value('id');
        Livewire::test(PartnerAnsicht::class, ['partner' => $mitglied])
            ->assertDontSee('keine Vereinbarung')
            ->assertSee('36,00')
            ->assertActionVisible(TestAction::make('beitragAendern')->arguments(['vereinbarung' => $vereinbarung]))
            ->assertActionVisible(TestAction::make('beitragsfrei')->arguments(['vereinbarung' => $vereinbarung]));

        // Der Filter in der Adresse zeigt die Liste für genau diese Mitgliedschaft
        $andere = app(Mitgliederverwaltung::class)->aufnehmen($oma, '2026-01-01', app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Zweitart', true, true));
        Livewire::test(Beitragsvereinbarungsliste::class, ['beitragsart' => $this->art, 'stichtag' => '2026-06-01', 'tableFilters' => ['mitgliedschaft' => ['nr' => $this->mitgliedschaft]]])
            ->assertCanSeeTableRecords([Mitgliedschaft::query()->findOrFail($this->mitgliedschaft)])
            ->assertCanNotSeeTableRecords([Mitgliedschaft::query()->findOrFail($andere)]);
    }
}

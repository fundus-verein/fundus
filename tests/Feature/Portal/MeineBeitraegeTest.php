<?php

declare(strict_types=1);

namespace Tests\Feature\Portal;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Portal\EigeneMitgliedschaft;
use App\Portal\Portalzugang;
use App\Support\Anzeige;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Portal › Meine Beiträge: Beitragsvereinbarung, Forderungen und Zahlungsstand, nur lesen (Fachkonzept 15.2, 7.8). */
final class MeineBeitraegeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $mia;

    private int $mitgliedschaft;

    private int $art;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test');
            app(Vereinsparameter::class)->festlegen('portal.aktiv', now()->toDateString(), true);
        });
        foreach (['beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich']] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Beitragsordnung (Test)', kommentar: 'Test', heute: '2020-01-01');
        }
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Jahresbeitrag');
        $this->mia = $this->person('Mia', 'Portal', 'mia@example.org');
        $mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Mitglied', true, true);
        // Mindestbeitrag (Vier-Augen: beantragen und umsetzen)
        $antrag = $this->mitZweitemFaktor($this->konto('Antrag'));
        $umsetzung = $this->mitZweitemFaktor($this->konto('Umsetzung'));
        $this->aktiveRolle($antrag, Rolle::Vorsitz);
        $this->aktiveRolle($umsetzung, Rolle::Vorsitz);
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($antrag->id, $this->art, $mitgliedsart, '2020-01-01', '10.22', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
        $this->mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($this->mia, '2020-01-01', $mitgliedsart);
        app(Beitragsvereinbarungen::class)->vereinbaren($this->mitgliedschaft, $this->art, '2020-01-01',
            ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);

        $this->actingAs(app(Portalzugang::class)->registrieren($this->mia, 'mia@example.org', 'sehr-geheim-1'), 'portal');
    }

    private function person(string $vorname, string $nachname, string $mail): int
    {
        $id = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => $vorname, 'nachname' => $nachname]);
        DB::transaction(function () use ($id, $mail): void {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');
            $anker = DB::table('email_adresse')->insertGetId(['partner_id' => $id]);
            DB::insert("insert into email_adresse_zustand (email_adresse_id, gueltig, adresse) values (?, daterange('2020-01-01', null), ?)", [$anker, $mail]);
        });

        return $id;
    }

    private function forderung(int $schuldner, string $betrag, string $faellig, ?int $mitgliedschaft = null, string $zeitraum = '[2020-01-01,2021-01-01)'): int
    {
        return (int) DB::transaction(function () use ($schuldner, $betrag, $faellig, $mitgliedschaft, $zeitraum): int {
            Kontext::vorgang(Aenderungsart::Ersterfassung, Quelle::Verwaltung, 'Test');

            return DB::table('forderung')->insertGetId([
                'schuldner_partner_id' => $schuldner, 'mitgliedschaft_id' => $mitgliedschaft, 'beitragsart_id' => $this->art,
                'leistungszeitraum' => $zeitraum, 'betrag' => $betrag, 'faellig_am' => $faellig,
                'entstehungsgrund' => 'umlage', 'zahlweise' => 'ueberweisung',
            ]);
        });
    }

    #[Test]
    public function zeigt_die_geltende_beitragsvereinbarung(): void
    {
        $this->get('/portal/beitraege')->assertOk()
            ->assertSee('Jahresbeitrag')->assertSee('24,00 €')->assertSee('Überweisung');
    }

    #[Test]
    public function zeigt_forderung_als_ueberfaellig_und_den_saldo(): void
    {
        $this->forderung($this->mia, '24.00', '2020-12-01', $this->mitgliedschaft);

        $this->get('/portal/beitraege')->assertOk()
            ->assertSee('überfällig')->assertSee('Noch zu zahlen')->assertSee('24,00 €');
    }

    /** Audit 22.12.2026, N14 */
    #[Test]
    public function zurzeit_meint_heute_und_nennt_die_vorgemerkte_aenderung(): void
    {
        $eigene = app(EigeneMitgliedschaft::class);
        $ab = $eigene->naechsterBeitragszeitraum();
        $this->get(route('portal.mitgliedschaft'))->assertOk()->assertSee('Zurzeit 24,00 € im Jahr. Eine Änderung')->assertSee('Zur Übersicht');

        $eigene->beitragAendern($this->mia, $eigene->beitraege($this->mia)[0]['id'], '36.00');
        $this->get(route('portal.mitgliedschaft'))->assertSee('Zurzeit 24,00 € im Jahr, ab '.Anzeige::datum($ab).' 36,00 €. Eine Änderung');
    }

    /** Audit 22.12.2026, N14: Der Beitrag des nächsten Jahres stand nach der Kündigung weiter da */
    #[Test]
    public function nach_der_kuendigung_ist_das_folgejahr_weg(): void
    {
        $ab = app(EigeneMitgliedschaft::class)->naechsterBeitragszeitraum();
        $bis = date('Y-m-d', (int) strtotime($ab.' +1 year'));
        $this->forderung($this->mia, '24.00', '2020-12-01', $this->mitgliedschaft);
        $this->forderung($this->mia, '36.00', $ab, $this->mitgliedschaft, "[{$ab},{$bis})");
        $this->get('/portal/beitraege')->assertSee('36,00 €')->assertSee('60,00 €');

        app(Mitgliederverwaltung::class)->kuendigenZumGeschaeftsjahresende($this->mitgliedschaft, now()->toDateString(), kommentar: 'Test');
        $this->get('/portal/beitraege')->assertDontSee('36,00 €')->assertDontSee('60,00 €')->assertSee('24,00 €');
        $this->assertSame([], app(EigeneMitgliedschaft::class)->beitraege($this->mia));
    }

    #[Test]
    public function fremde_forderungen_bleiben_unsichtbar(): void
    {
        $fremd = $this->person('Frieda', 'Fremd', 'frieda@example.org');
        $this->forderung($fremd, '99.00', '2020-12-01');
        // Für Mias Mitgliedschaft zahlt ein anderer: Name und Betrag gehören nicht in Mias Sicht
        $this->forderung($fremd, '77.00', '2020-12-01', $this->mitgliedschaft);

        $this->get('/portal/beitraege')->assertOk()
            ->assertDontSee('99,00')->assertDontSee('77,00')->assertDontSee('Fremd')
            ->assertSee('Es wurden noch keine Beiträge für Sie berechnet.');
    }

    #[Test]
    public function ohne_anmeldung_kein_zugang(): void
    {
        auth('portal')->logout();
        $this->get('/portal/beitraege')->assertRedirect();
    }
}

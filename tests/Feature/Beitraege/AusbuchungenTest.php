<?php

declare(strict_types=1);

namespace Tests\Feature\Beitraege;

use App\Beitraege\Ausbuchungen;
use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Mahnungen;
use App\Beitraege\Mitgliedskonto;
use App\Filament\Arbeitslisten;
use App\Filament\Querverweise;
use App\Filament\Seiten\BeitraegeUndLastschrift\Mahnungsliste;
use App\Filament\Seiten\Vorstand\Beschlussliste;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kommunikation\Beitragsangaben;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Lastschriftlaeufe;
use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Mitgliedsnummer;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Wiedervorlagen\Bezug;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Ausbuchung uneinbringlicher Forderungen mit Freigabe oder Nachkontrolle (Fachkonzept 7.10, I63, I64) */
final class AusbuchungenTest extends TestCase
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
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Testmitglied', true, true);
        foreach ([
            'beitrag.modell' => 'frei',
            'beitrag.rhythmen' => ['jaehrlich'],
            'beitrag.faelligkeit_monate' => 11,
            'lastschrift.glaeubiger_id' => 'DE98ZZZ09999999999',
            'lastschrift.name_bei_bank' => 'Testverein Förderverein e. V.',
        ] as $schluessel => $wert) {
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

    /** @return array{partner: int, mitgliedschaft: int, nummer: string} Mitglied, das überweist, mit Forderung über 24 € */
    private function mitglied(string $nachname, ?string $iban = null, string $zahlweise = 'ueberweisung'): array
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Erika', 'nachname' => $nachname]);
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2026-01-01', $this->mitgliedsart);
        $mandat = null;
        if ($iban !== null) {
            $konto = app(Bankverbindungen::class)->anlegen($partner, '2026-01-01', 'Erika '.$nachname, $iban);
            if ($zahlweise === 'lastschrift') {
                $mandat = app(Mandate::class)->erteilen($partner, $konto, '2026-01-01', 'Beitrittserklärung (Test)');
            }
        }
        app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $this->art, '2026-01-01', array_filter([
            'jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => $zahlweise, 'sepa_mandat_id' => $mandat,
        ]));

        return [
            'partner' => $partner,
            'mitgliedschaft' => $mitgliedschaft,
            'nummer' => app(Mitgliedsnummer::class)->anzeigen((int) DB::table('mitgliedschaft')->where('id', $mitgliedschaft)->value('mitgliedsnummer')),
        ];
    }

    private function forderung(int $mitgliedschaft): int
    {
        return (int) DB::table('forderung')->where('mitgliedschaft_id', $mitgliedschaft)->value('id');
    }

    /** Bringt die Forderungen durch beide Mahnstufen; ab dem 12.01.2027 stehen sie vor dem Vorstand. */
    private function durchgemahnt(): void
    {
        $mahnungen = app(Mahnungen::class);
        foreach (['2026-12-15', '2026-12-29'] as $tag) {
            foreach ($mahnungen->faellig($tag) as $f) {
                if ($f['stufe'] !== null) {
                    $mahnungen->vermerken($this->kasse, $f['partner_id'], $f['stufe']['id'], 'telefonisch (Test)', $tag);
                }
            }
        }
    }

    #[Test]
    public function ausbuchen_mit_freigabe_ablehnung_und_nachkontrolle(): void
    {
        $ausbuchungen = app(Ausbuchungen::class);
        $anna = $this->mitglied('Anna');
        $bert = $this->mitglied('Bert');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $this->durchgemahnt();
        $forderung = $this->forderung($anna['mitgliedschaft']);

        // Mit eingeschalteter Freigabe wartet die Ausbuchung auf eine zweite Person
        Carbon::setTestNow('2027-01-13 10:00:00');
        $erste = $ausbuchungen->beantragen($this->kasse, $forderung, 'verzogen, unbekannt (Test)');
        $this->assertSame('wartet', DB::scalar('select ausbuchung_stand(?)', [$erste]));
        $stand = fn (): \stdClass => DB::selectOne('select ausbuchung, offen::text as offen, ausgebucht::text as ausgebucht from forderung_stand where forderung_id = ?', [$forderung]);
        $this->assertSame(['wartet', '24.00', '0'], [$stand()->ausbuchung, $stand()->offen, $stand()->ausgebucht], 'Wartende Ausbuchung mindert den offenen Betrag noch nicht');
        $this->assertSame('24.00', Beitragsangaben::offenPerUeberweisung($anna['partner']));
        $this->assertSame([$bert['partner']], array_column(app(Mahnungen::class)->faellig(), 'partner_id'), 'Wartende Ausbuchung wird nicht gemahnt');
        try {
            $ausbuchungen->entscheiden($this->kasse, $erste, true);
            $this->fail('Selbst freigegeben');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('andere Person', $e->getMessage());
        }
        try {
            DB::transaction(fn () => DB::table('ausbuchung')->where('id', $erste)->update(['entschieden_am' => now(), 'entscheidung' => 'freigegeben', 'entschieden_von' => $this->kasse]));
            $this->fail('Selbst freigegeben am Dienst vorbei');
        } catch (QueryException $e) {
            $this->assertStringContainsString('I63', $e->getMessage());
        }

        // Ablehnen braucht einen Grund; danach kann neu beantragt werden
        $vorstand = $this->konto('Vorstand')->id;
        try {
            $ausbuchungen->entscheiden($vorstand, $erste, false, ' ');
            $this->fail('Ablehnung ohne Grund');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('begründen', $e->getMessage());
        }
        $ausbuchungen->entscheiden($vorstand, $erste, false, 'erst Adresse ermitteln (Test)');
        $zweite = $ausbuchungen->beantragen($this->kasse, $forderung, 'Adresse nicht zu ermitteln (Test)');
        try {
            DB::transaction(fn () => DB::table('ausbuchung')->insert(['forderung_id' => $forderung, 'betrag' => '24.00', 'grund' => 'doppelt', 'ohne_zweitfreigabe' => false, 'beantragt_von' => $this->kasse]));
            $this->fail('Zweite offene Ausbuchung');
        } catch (QueryException $e) {
            $this->assertStringContainsString('wartet auf die Freigabe', $e->getMessage());
        }
        $ausbuchungen->entscheiden($vorstand, $zweite, true);
        $this->assertSame('wirksam', DB::scalar('select ausbuchung_stand(?)', [$zweite]));
        $this->assertFalse((bool) DB::table('ausbuchung')->where('id', $zweite)->value('ohne_zweitfreigabe'));

        // Wirksam ausgebucht: nicht mehr offen, auch nicht im Brief (Platzhalter beitrag_offen, 2.12.2026)
        $this->assertSame(['wirksam', '0.00', '24.00'], [$stand()->ausbuchung, $stand()->offen, $stand()->ausgebucht]);
        $this->assertSame('', Beitragsangaben::offenPerUeberweisung($anna['partner']));
        // Die Forderung bleibt offen, zählt aber nicht mehr im Saldo
        $konto = app(Mitgliedskonto::class)->fuerPartner($anna['partner'], '2027-01-13');
        $this->assertSame(['24.00', '24.00', '0.00'], [$konto['forderungen'][0]['offen'], $konto['ausgebucht'], $konto['saldo']]);
        // Für viele auf einmal (Löschliste) kommt dasselbe heraus, in Cent und nur, wo etwas offen ist
        $this->assertSame([$bert['partner'] => 2400], array_filter(app(Mitgliedskonto::class)->salden([$anna['partner'], $bert['partner']])));
        // Beide Anträge stehen mit Entscheidung und Bemerkung im Mitgliedskonto (Abgleich „Daten ohne Anzeige“)
        $vermerke = implode("\n", $konto['forderungen'][0]['vermerke']);
        $this->assertStringContainsString('abgelehnt', $vermerke);
        $this->assertStringContainsString('erst Adresse ermitteln (Test)', $vermerke);
        $this->assertStringContainsString('freigegeben von ', $vermerke);

        // Freigabe ausgeschaltet: sofort wirksam, gekennzeichnet für die Nachkontrolle (I64)
        app(Vereinsparameter::class)->festlegen('freigabe.ausbuchung', '2027-01-01', false, grundlage: 'Vorstandsbeschluss (Test)', kommentar: 'Test', heute: '2027-01-01');
        $dritte = $ausbuchungen->beantragen($this->kasse, $this->forderung($bert['mitgliedschaft']), 'Insolvenz (Test)');
        $this->assertSame('wirksam', DB::scalar('select ausbuchung_stand(?)', [$dritte]));
        $this->assertTrue((bool) DB::table('ausbuchung')->where('id', $dritte)->value('ohne_zweitfreigabe'));
        $this->assertSame([], app(Mahnungen::class)->faellig());
        $this->assertSame('Korrektur', DB::table('aenderungsprotokoll')->where('tabelle', 'ausbuchung')->orderBy('lfd_nr')->value('aenderungsart'));
    }

    #[Test]
    public function ausbuchung_in_der_oberflaeche_freigeben(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $dora = $this->mitglied('Dora');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $this->durchgemahnt();
        Carbon::setTestNow('2027-01-13 10:00:00');

        $this->anmelden(Rolle::Kasse);
        Livewire::test(Mahnungsliste::class)
            ->assertSee('Vorlage an den Vorstand')
            ->callAction(TestAction::make('ausbuchen')->table($dora['partner'].'-vorstand'), ['grund' => 'verzogen (Test)'])
            ->assertNotified('Ausbuchung vermerkt')
            ->assertSee('Ausbuchung freigeben')
            ->assertActionDisabled(TestAction::make('freigeben')->table('ausbuchung-'.DB::table('ausbuchung')->value('id')));

        $this->anmelden(Rolle::Vorsitz);
        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(1, $liste['Ausbuchungen freigeben']['anzahl']);
        Livewire::test(Mahnungsliste::class)
            ->callAction(TestAction::make('freigeben')->table('ausbuchung-'.DB::table('ausbuchung')->value('id')))
            ->assertNotified('Ausbuchung freigegeben');
        $this->assertSame('wirksam', DB::scalar('select ausbuchung_stand(id) from ausbuchung'));
    }

    #[Test]
    public function ausbuchen_ohne_mahnstufe_aber_nicht_im_lastschriftlauf(): void
    {
        // 5.12.2026: Die Kasse darf jederzeit ausbuchen, z. B. einen Härtefall nach einer Rücklastschrift
        $ausbuchungen = app(Ausbuchungen::class);
        $emil = $this->mitglied('Emil');
        $fritz = $this->mitglied('Fritz', 'DE02120300000000202051', 'lastschrift');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $id = $ausbuchungen->beantragen($this->kasse, $this->forderung($emil['mitgliedschaft']), 'Härtefall, Rücklastschrift MS02 (Test)');
        $this->assertSame('wartet', DB::scalar('select ausbuchung_stand(?)', [$id]));

        // Steckt die Forderung in einem laufenden Lastschriftlauf, erst den Lauf abwarten
        app(Lastschriftlaeufe::class)->erstellen($this->kasse, '2026-12-17', '2026-12-31');
        $imLauf = $this->forderung($fritz['mitgliedschaft']);
        $this->assertNotNull(DB::table('forderung_stand')->where('forderung_id', $imLauf)->value('laufstatus'));
        try {
            $ausbuchungen->beantragen($this->kasse, $imLauf, 'Härtefall (Test)');
            $this->fail('Ausbuchung im laufenden Lastschriftlauf');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Lastschriftlauf', $e->getMessage());
        }
    }

    #[Test]
    public function ausbuchung_und_beschluss_verweisen_aufeinander(): void
    {
        // Verknüpfungen V8/V9 (6.12.2026): vom Mitgliedskonto zum Beschluss, vom Beschluss zum Mitglied, von der Wiedervorlage zum Beschluss
        Filament::setCurrentPanel('verwaltung');
        $gerd = $this->mitglied('Gerd');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $vorstand = app(Gremien::class)->organ(Gremienart::Vorstand) ?? app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'V');
        $beschluss = app(Beschluesse::class)->erfassen($vorstand, '2026-12-01', 'sitzung', 'Beitrag erlassen', 'Der Beitrag 2026 von Gerd wird erlassen.');
        app(Ausbuchungen::class)->beantragen($this->kasse, $this->forderung($gerd['mitgliedschaft']), 'Härtefall (Test)', $beschluss);

        $this->anmelden(Rolle::Vorsitz);
        $konto = app(Mitgliedskonto::class)->fuerPartner($gerd['partner'], now()->toDateString());
        $this->assertSame([$beschluss], array_map(fn (\stdClass $b): int => (int) $b->id, $konto['forderungen'][0]['wege']['beschluesse']));
        $this->assertSame('Erika Gerd', app(Ausbuchungen::class)->zumBeschluss($beschluss)[0]->name);
        $url = (string) Querverweise::beschluss($beschluss);
        $this->assertStringContainsString('tableActionRecord='.$beschluss, $url);
        $this->assertSame($url, Bezug::Beschluss->url($beschluss));
        Livewire::test(Beschlussliste::class)
            ->mountAction(TestAction::make('ansehen')->table((string) $beschluss))
            ->assertMountedActionModalSee(['Ausbuchungen', 'Erika Gerd']);
    }
}

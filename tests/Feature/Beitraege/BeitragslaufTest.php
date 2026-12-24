<?php

declare(strict_types=1);

namespace Tests\Feature\Beitraege;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragslaufpruefung;
use App\Beitraege\Beitragslaufstand;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Mitgliedskonto;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragslaufseite;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragssatzliste;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragsvereinbarungsliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Spaltenfilter\Spaltenfilter;
use App\Kommunikation\Mustertexte;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Lastschrift\Mandatsbitten;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Tables\Contracts\HasTable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Beitragslauf mit Sollstellung (Fachkonzept 7.4, I28, I66) */
final class BeitragslaufTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Beitragslauf $lauf;

    private Beitragsvereinbarungen $vereinbarungen;

    private int $art;

    private int $mitgliedsart;

    /** @var array{0: int, 1: int} Antrag und Umsetzung des Beitragssatzes (Vier-Augen) */
    private array $vorstand;

    protected function setUp(): void
    {
        parent::setUp();

        // Uhr festhalten: Die Tests arbeiten mit festen Daten rund um den 1.1.2027. Ohne feste Uhr werden sie rot,
        // sobald diese mehr als 30 Tage zurückliegen (Begründungspflicht bei Rückwirkung, Fachkonzept 3.8).
        $this->travelTo('2026-12-15 10:00');
        $this->lauf = app(Beitragslauf::class);
        $this->vereinbarungen = app(Beitragsvereinbarungen::class);
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Testmitglied', true, true);

        foreach ([
            'beitrag.modell' => 'frei',
            'beitrag.rhythmen' => ['jaehrlich', 'vierteljaehrlich', 'monatlich'],
            'beitrag.anteilig_bei_eintritt' => 'monatsanteilig',
            'beitrag.faelligkeit_monate' => 11,
        ] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Beitragsordnung (Test)', kommentar: 'Test', heute: '2020-01-01');
        }

        // Mindestbeitrag 10,22 € (Vier-Augen: beantragen und umsetzen)
        $this->vorstand = [$this->vorstand('Antrag'), $this->vorstand('Umsetzung')];
        $this->satz('2026-01-01', '10.22');
    }

    private function vorstand(string $name): int
    {
        $user = $this->mitZweitemFaktor($this->konto($name));
        $this->aktiveRolle($user, Rolle::Vorsitz);

        return $user->id;
    }

    private function satz(string $ab, string $mindestbetrag): void
    {
        $saetze = app(Beitragssaetze::class);
        if ($saetze->festlegen($this->vorstand[0], $this->art, $this->mitgliedsart, $ab, $mindestbetrag, null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($this->vorstand[1], (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
    }

    /** @return array{0: int, 1: int} Partner und Mitgliedschaft */
    private function mitglied(string $nachname, string $ab = '2026-01-01'): array
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Test', 'nachname' => $nachname]);

        return [$partner, app(Mitgliederverwaltung::class)->aufnehmen($partner, $ab, $this->mitgliedsart)];
    }

    /** @param  array{jahresbetrag?: string, rhythmus?: string, zahlweise?: string, befreiungsgrund?: string, sepa_mandat_id?: int}  $zustand */
    private function vereinbaren(int $mitgliedschaft, array $zustand, string $ab = '2026-01-01'): int
    {
        return $this->vereinbarungen->vereinbaren($mitgliedschaft, $this->art, $ab, $zustand);
    }

    /** Rollen sind frei kombinierbar: weitere Rollen kommen zur ersten dazu. */
    private function mandat(int $partner, string $iban): int
    {
        $konto = app(Bankverbindungen::class)->anlegen($partner, '2026-01-01', 'Test Kontoinhaber', $iban);

        return app(Mandate::class)->erteilen($partner, $konto, '2026-01-01', 'Beitrittserklärung (Test)');
    }

    /**
     * @param  array{positionen: list<array{mitgliedschaft_id: int}>}  $vorschau
     * @return array<string, mixed>
     */
    private static function position(array $vorschau, int $mitgliedschaft): array
    {
        foreach ($vorschau['positionen'] as $p) {
            if ($p['mitgliedschaft_id'] === $mitgliedschaft) {
                return $p;
            }
        }
        self::fail("Mitgliedschaft {$mitgliedschaft} fehlt in der Soll-Liste");
    }

    /**
     * @template T of object
     *
     * @param  Testable<Component>  $test
     * @param  class-string<T>  $klasse
     * @return T
     */
    private static function als(Testable $test, string $klasse): object
    {
        $seite = $test->instance();
        self::assertInstanceOf($klasse, $seite);

        return $seite;
    }

    /** @return list<mixed> Datensätze der angezeigten Seite */
    private static function datensaetze(HasTable $seite): array
    {
        $r = $seite->getTableRecords();

        return array_values($r instanceof Collection ? $r->all() : $r->items());
    }

    #[Test]
    public function vorschau_ist_vollstaendige_soll_liste_mit_abstimmsumme(): void
    {
        // Lastschrift mit aktivem Mandat, fällig am 1.12. (Fälligkeit 11 Monate nach Jahresbeginn)
        [$pa, $a] = $this->mitglied('Lastschrift');
        $this->vereinbaren($a, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift', 'sepa_mandat_id' => $this->mandat($pa, 'DE89370400440532013000')]);
        // Überweisung vierteljährlich: vier gleiche Teile, fällig spätestens im letzten Monat jedes Quartals
        [, $b] = $this->mitglied('Quartal');
        $this->vereinbaren($b, ['jahresbetrag' => '60.00', 'rhythmus' => 'vierteljaehrlich', 'zahlweise' => 'ueberweisung']);
        // befreit
        [, $c] = $this->mitglied('Ehrenmitglied');
        $this->vereinbaren($c, ['befreiungsgrund' => 'Ehrenmitglied laut Beschluss (Test)']);
        // keine Vereinbarung
        [, $d] = $this->mitglied('Ohnevereinbarung');
        // Lastschrift ohne Mandat: Problemfall, die Forderung entsteht trotzdem
        [, $e] = $this->mitglied('Ohnemandat');
        $this->vereinbaren($e, ['jahresbetrag' => '12.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift']);
        // Eintritt im Mai: monatsanteilig 8/12
        [, $f] = $this->mitglied('Eintritt', '2027-05-10');
        $this->vereinbaren($f, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'bar'], '2027-05-10');
        // Überweisung jährlich; zahlen die Eltern, steht das als Kontoinhaber an der Bankverbindung, nicht als anderer Schuldner (8.2)
        [$pg, $g] = $this->mitglied('Familie');
        $this->vereinbaren($g, ['jahresbetrag' => '30.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        // monatlich: Rundungsrest im letzten Monat
        [, $h] = $this->mitglied('Monatlich');
        $this->vereinbaren($h, ['jahresbetrag' => '10.22', 'rhythmus' => 'monatlich', 'zahlweise' => 'ueberweisung']);
        // ruht das ganze Jahr: nicht in der Liste
        [, $i] = $this->mitglied('Ruhend');
        app(Mitgliederverwaltung::class)->ruhenLassen($i, '2026-06-01', kommentar: 'Rückwirkend nachgetragen (Test)');

        $v = $this->lauf->vorschau($this->art, 2027);

        $this->assertSame(['2027-01-01', '2028-01-01'], [$v['von'], $v['bis']]);
        $this->assertSame(8, $v['anzahl']);
        $this->assertNotContains($i, array_column($v['positionen'], 'mitgliedschaft_id'));
        $this->assertSame(8, array_sum(array_column($v['gruppen'], 'anzahl')));

        $pos = self::position($v, $a);
        $this->assertSame('lastschrift', $pos['gruppe']);
        $this->assertSame([['von' => '2027-01-01', 'bis' => '2028-01-01', 'betrag' => '24.00', 'faellig_am' => '2027-12-01', 'bezeichnung' => '2027']], $pos['forderungen']);

        $pos = self::position($v, $b);
        $this->assertSame('ueberweisung', $pos['gruppe']);
        $this->assertSame(['15.00', '15.00', '15.00', '15.00'], array_column($pos['forderungen'], 'betrag'));
        $this->assertSame(['2027-03-01', '2027-06-01', '2027-09-01', '2027-12-01'], array_column($pos['forderungen'], 'faellig_am'));

        $this->assertSame('beitragsfrei', self::position($v, $c)['gruppe']);
        $this->assertSame([], self::position($v, $c)['forderungen']);

        $pos = self::position($v, $d);
        $this->assertSame('problemfall', $pos['gruppe']);
        $this->assertSame([], $pos['forderungen']);
        $this->assertStringContainsString('keine Beitragsvereinbarung', implode(' ', $pos['hinweise']));

        $pos = self::position($v, $e);
        $this->assertSame('problemfall', $pos['gruppe']);
        $this->assertContains('Lastschrift, aber in der Beitragsvereinbarung ist am 01.01.2027 kein Mandat eingetragen', $pos['hinweise']);
        $this->assertCount(1, $pos['forderungen']);

        $pos = self::position($v, $f);
        $this->assertSame('bar', $pos['gruppe']);
        $this->assertSame('16.00', $pos['jahresbetrag']);
        $this->assertSame('2027-12-01', $pos['forderungen'][0]['faellig_am']);
        $this->assertContains('anteilig 8/12', $pos['hinweise']);

        $pos = self::position($v, $g);
        $this->assertSame('ueberweisung', $pos['gruppe']);
        $this->assertSame($pg, $pos['schuldner_partner_id']);

        $pos = self::position($v, $h);
        $this->assertCount(12, $pos['forderungen']);
        $this->assertSame('0.85', $pos['forderungen'][0]['betrag']);
        $this->assertSame('0.87', $pos['forderungen'][11]['betrag']);
        $this->assertSame('2027-01-01', $pos['forderungen'][0]['faellig_am']);

        // 24 + 60 + 12 + 16 + 30 + 10,22
        $this->assertSame('152.22', $v['summe']);
        $this->assertSame('24.00', $v['gruppen']['lastschrift']['summe']);
        $this->assertSame('12.00', $v['gruppen']['problemfall']['summe']);
        $this->assertSame(1 + 4 + 1 + 1 + 1 + 12, $v['anzahl_forderungen']);
    }

    #[Test]
    public function stichtag_faelligkeit_rechnet_mit_dem_stand_am_faelligkeitstag(): void
    {
        // 27.11.2026: Nur Jahresbeiträge, Lauf im November; eine Änderung im Juni gilt schon in diesem Jahr
        [, $alt] = $this->mitglied('Alt');
        $v = $this->vereinbaren($alt, ['jahresbetrag' => '20.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        $this->vereinbarungen->aendern($v, '2026-06-01', ['jahresbetrag' => '30.00'], kommentar: 'Erhöht (Test)');
        [, $neu] = $this->mitglied('Neu', '2026-12-15');
        $this->vereinbaren($neu, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung'], '2026-12-15');

        $this->assertSame(['2026-01-01', '20.00'], [self::position($this->lauf->vorschau($this->art, 2026), $alt)['stichtag'], self::position($this->lauf->vorschau($this->art, 2026), $alt)['jahresbetrag']]);

        app(Vereinsparameter::class)->festlegen('beitrag.stichtag', '2020-01-01', 'faelligkeit', grundlage: 'Beitragsordnung (Test)', kommentar: 'Test', heute: '2020-01-01');
        $vorschau = $this->lauf->vorschau($this->art, 2026);
        $p = self::position($vorschau, $alt);
        $this->assertSame(['2026-12-01', '30.00'], [$p['stichtag'], $p['jahresbetrag']]);
        $this->assertSame('2026-12-01', $p['forderungen'][0]['faellig_am']);
        // Eintritt nach dem Fälligkeitstag: Stichtag ist der Eintritt, monatsanteilig ein Zwölftel
        $q = self::position($vorschau, $neu);
        $this->assertSame(['2026-12-15', '2.00'], [$q['stichtag'], $q['jahresbetrag']]);
        $this->assertSame('faelligkeit', $vorschau['parameter']['beitrag.stichtag']);
    }

    #[Test]
    public function eintritt_im_laufe_des_jahres_zeigt_den_namen(): void
    {
        // Partner erst am Eintrittstag erfasst: Zum Jahresbeginn (Stichtag des Laufs) gibt es ihn noch
        // nicht. Die Sollliste zeigt den Namen trotzdem (Name am Stichtag der Position).
        $partner = app(Partnerverwaltung::class)->personAnlegen('2026-03-17', ['vorname' => 'Test', 'nachname' => 'Spaeteintritt']);
        $id = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2026-03-17', $this->mitgliedsart);
        $this->vereinbaren($id, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung'], '2026-03-17');

        $pos = self::position($this->lauf->vorschau($this->art, 2026), $id);

        $this->assertContains('Eintritt am 17.03.2026', $pos['hinweise']);
        $this->assertIsString($pos['name']);
        $this->assertStringContainsString('Spaeteintritt', $pos['name']);
        $this->assertSame($pos['name'], $pos['schuldner']);
    }

    #[Test]
    public function soll_liste_laesst_sich_filtern_sortieren_und_fuehrt_zur_maske(): void
    {
        Filament::setCurrentPanel('verwaltung');
        [, $a] = $this->mitglied('Abarbeiten');
        $this->vereinbaren($a, ['jahresbetrag' => '36.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        [, $b] = $this->mitglied('Bohnevereinbarung');
        $this->anmelden(Rolle::Kasse);

        $test = Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'liste'])->call('loadTable');
        $zeilen = fn (): array => array_map(fn (mixed $z): int => is_array($z) ? (int) $z['mitgliedschaft_id'] : 0, self::datensaetze(self::als($test, Beitragslaufseite::class)));

        // Spalte „Hinweise“ (berechnet): Häkchen auf den einen Hinweis, wie in Excel
        $menue = self::als($test, Beitragslaufseite::class)->spaltenfilterWerte('hinweise');
        $this->assertSame(Spaltenfilter::WERTE, $menue['art'] ?? null);
        $this->assertContains('keine Beitragsvereinbarung am 01.01.2027', array_column($menue['werte'], 'text'));
        $test->call('spaltenfilterSetzen', 'hinweise', ['art' => 'werte', 'werte' => ['keine Beitragsvereinbarung am 01.01.2027']]);
        $this->assertSame([$b], $zeilen());

        // Der Hinweis führt in die Maske, die ihn erledigt (Beitrag vereinbaren)
        $test->assertSee('tableAction=vereinbaren', false);

        // Filter entfernen, dann nach Name absteigend sortieren (records()-Tabelle, sortiert Fundus selbst)
        $test->call('spaltenfilterSetzen', 'hinweise', ['art' => 'werte', 'werte' => []]);
        $test->call('sortTable', 'name', 'desc');
        $ids = $zeilen();
        $this->assertLessThan(array_search($a, $ids, true), array_search($b, $ids, true));
    }

    #[Test]
    public function mandat_im_laufe_des_jahres_zieht_den_beitrag_dieses_jahres_ein(): void
    {
        // Überweisung ab Jahresbeginn, Mandat am 21.07.2027 erteilt: Die Vereinbarung wechselt an diesem Tag
        // auf Lastschrift. Fällig ist am 01.12., also zieht der Lauf 2027 schon per Lastschrift ein.
        [$pa, $a] = $this->mitglied('Spaetmandat');
        $id = $this->vereinbaren($a, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung'], '2027-01-01');
        $konto = app(Bankverbindungen::class)->anlegen($pa, '2027-07-21', 'Test Kontoinhaber', 'DE89370400440532013000');
        $mandat = app(Mandate::class)->erteilen($pa, $konto, '2027-07-21', 'Beitrittserklärung (Test)');
        $this->vereinbarungen->aendern($id, '2027-07-21', ['zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandat]);

        // Mandat erst nach der Fälligkeit (02.12.): Dieses Jahr bleibt es bei der Überweisung
        [$pb, $b] = $this->mitglied('Zuspaet');
        $idB = $this->vereinbaren($b, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung'], '2027-01-01');
        $kontoB = app(Bankverbindungen::class)->anlegen($pb, '2027-12-02', 'Test Kontoinhaber', 'DE02120300000000202051');
        $mandatB = app(Mandate::class)->erteilen($pb, $kontoB, '2027-12-02', 'Beitrittserklärung (Test)');
        $this->vereinbarungen->aendern($idB, '2027-12-02', ['zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandatB]);

        $v = $this->lauf->vorschau($this->art, 2027);

        $pos = self::position($v, $a);
        $this->assertSame(['lastschrift', 'lastschrift', $mandat], [$pos['gruppe'], $pos['zahlweise'], $pos['sepa_mandat_id']]);
        $this->assertSame('24.00', $pos['forderungen'][0]['betrag']);
        $this->assertContains('Zahlweise am Fälligkeitstag 01.12.2027: lastschrift', $pos['hinweise']);

        $pos = self::position($v, $b);
        $this->assertSame(['ueberweisung', null], [$pos['gruppe'], $pos['sepa_mandat_id']]);
    }

    #[Test]
    public function mindestbeitrag_gesperrtes_mandat_und_austritt_werden_gemeldet(): void
    {
        [$pa, $a] = $this->mitglied('Gesperrt');
        $mandat = $this->mandat($pa, 'DE89370400440532013000');
        $this->vereinbaren($a, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandat]);
        app(Mandate::class)->sperren($mandat, '2027-10-01', 'Rücklastschrift Konto erloschen (Test)');

        // vereinbart 11 €, der Mindestbeitrag steigt 2027 auf 12 € (I28): Forderung über 11 €, Problemfall
        [, $b] = $this->mitglied('Unterminimum');
        $this->vereinbaren($b, ['jahresbetrag' => '11.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        $this->satz('2027-01-01', '12.00');

        [, $c] = $this->mitglied('Austritt');
        $this->vereinbaren($c, ['jahresbetrag' => '20.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        app(Mitgliederverwaltung::class)->kuendigen($c, '2027-03-01', '2027-07-01', kommentar: 'Test');

        $v = $this->lauf->vorschau($this->art, 2027);

        $pos = self::position($v, $a);
        $this->assertSame('problemfall', $pos['gruppe']);
        $this->assertStringContainsString('am 01.12.2027 nicht aktiv (gesperrt)', implode(' ', $pos['hinweise']));

        $pos = self::position($v, $b);
        $this->assertSame('problemfall', $pos['gruppe']);
        $this->assertSame('11.00', $pos['forderungen'][0]['betrag']);
        $this->assertStringContainsString('unter dem Mindestbeitrag 12,00 €', implode(' ', $pos['hinweise']));

        $pos = self::position($v, $c);
        $this->assertSame('ueberweisung', $pos['gruppe']);
        $this->assertStringContainsString('Austritt am 01.07.2027', implode(' ', $pos['hinweise']));
        // Fälligkeit nach dem Austritt ist hier gewollt: Der Beitrag gilt für das ganze Jahr
        $this->assertSame('20.00', $pos['forderungen'][0]['betrag']);
    }

    #[Test]
    public function ausfuehren_schreibt_momentaufnahme_und_forderungen_unveraenderlich(): void
    {
        [$pa, $a] = $this->mitglied('Lastschrift');
        $mandat = $this->mandat($pa, 'DE89370400440532013000');
        $this->vereinbaren($a, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandat]);
        [, $d] = $this->mitglied('Ohnevereinbarung');
        $user = $this->mitZweitemFaktor($this->konto('Kasse'))->id;

        $lauf = $this->lauf->ausfuehren($user, $this->art, 2027);

        $kopf = DB::table('beitragslauf')->where('id', $lauf)->first();
        $this->assertNotNull($kopf);
        $this->assertSame(2, $kopf->anzahl_mitgliedschaften);
        $this->assertSame(1, $kopf->anzahl_forderungen);
        $this->assertSame('24.00', $kopf->summe);
        $this->assertSame('monatsanteilig', json_decode($kopf->parameter, true)['beitrag.anteilig_bei_eintritt']);

        $momentaufnahme = DB::table('beitragslauf_position')->where('beitragslauf_id', $lauf)->orderBy('id')->get()->all();
        $this->assertCount(2, $momentaufnahme);
        $this->assertSame(['lastschrift', 'problemfall'], array_column($momentaufnahme, 'gruppe'));
        $this->assertSame('10.22', $momentaufnahme[0]->mindestbetrag);
        $this->assertSame('{"keine Beitragsvereinbarung am 01.01.2027"}', $momentaufnahme[1]->hinweise);

        $forderung = DB::table('forderung')->where('beitragslauf_id', $lauf)->sole();
        $this->assertSame([$pa, $a, '24.00', '2027-12-01', 'lastschrift', $mandat, 'Testbeitrag 2027'],
            [$forderung->schuldner_partner_id, $forderung->mitgliedschaft_id, $forderung->betrag, $forderung->faellig_am, $forderung->zahlweise, $forderung->sepa_mandat_id, $forderung->bezug]);
        $this->assertSame('[2027-01-01,2028-01-01)', $forderung->leistungszeitraum);
        $this->assertSame('Beitragslauf Testbeitrag 2027', DB::table('aenderungsprotokoll')->where('tabelle', 'forderung')->value('vorgang'));

        // Ein Jahr wird je Beitragsart nur einmal erhoben
        try {
            $this->lauf->ausfuehren($user, $this->art, 2027);
            $this->fail('Zweiter Lauf hätte scheitern müssen');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('schon einen Beitragslauf', $e->getMessage());
        }
        $this->assertSame($lauf, $this->lauf->vorschau($this->art, 2027)['bereits_ausgefuehrt']);

        // Forderungen und Momentaufnahme ändern sich nie: Die Anwendung hat kein Recht dazu, und
        // für den Eigentümer steht der Trigger davor (die Testdaten sieht er nicht, darum über den Katalog)
        foreach (['forderung' => 'betrag', 'beitragslauf_position' => 'gruppe', 'beitragslauf' => 'summe'] as $tabelle => $spalte) {
            try {
                DB::transaction(fn () => DB::table($tabelle)->where('id', '>', 0)->update([$spalte => DB::raw($spalte)]));
                $this->fail("{$tabelle} ließ sich ändern");
            } catch (QueryException $e) {
                $this->assertStringContainsString('permission denied', $e->getMessage());
            }
            $this->assertTrue((bool) DB::scalar("select exists (select from pg_trigger where tgname = 'unveraenderlich' and tgrelid = ?::regclass)", [$tabelle]));
        }
    }

    #[Test]
    public function stand_vor_und_nach_dem_lauf_zeigt_dieselben_gruppen_und_summen(): void
    {
        [$pa, $a] = $this->mitglied('Lastschrift');
        $mandat = $this->mandat($pa, 'DE89370400440532013000');
        $this->vereinbaren($a, ['jahresbetrag' => '24.00', 'rhythmus' => 'vierteljaehrlich', 'zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandat]);
        [, $b] = $this->mitglied('Ueberweisung');
        $this->vereinbaren($b, ['jahresbetrag' => '12.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        $this->mitglied('Ohnevereinbarung');
        $stand = app(Beitragslaufstand::class);

        // Ohne Beitragsart: leer, aber mit dem Beitragsjahr
        $leer = $stand->ermitteln(null, 2027);
        $this->assertNull($leer['vorschau']);
        $this->assertSame(['2027-01-01', '2028-01-01', 0, '0.00'], [$leer['stand']['von'], $leer['stand']['bis'], $leer['stand']['anzahl'], $leer['stand']['summe']]);

        // Vor dem Lauf: die gerechnete Vorschau
        $vorher = $stand->ermitteln($this->art, 2027);
        $this->assertNotNull($vorher['vorschau']);
        $this->assertNull($vorher['stand']['lauf']);
        $this->assertSame([3, 5, '36.00'], [$vorher['stand']['anzahl'], $vorher['stand']['anzahl_forderungen'], $vorher['stand']['summe']]);

        // Nach dem Lauf: die Momentaufnahme mit denselben Gruppen und Summen (Abstimmsumme, I66)
        $this->lauf->ausfuehren($this->mitZweitemFaktor($this->konto('Kasse'))->id, $this->art, 2027);
        $nachher = $stand->ermitteln($this->art, 2027);
        $this->assertNull($nachher['vorschau']);
        $this->assertNotNull($nachher['stand']['lauf']);
        foreach (['von', 'bis', 'gruppen', 'anzahl', 'anzahl_forderungen', 'summe'] as $feld) {
            $this->assertSame($vorher['stand'][$feld], $nachher['stand'][$feld], $feld);
        }
        $this->assertSame(array_column($vorher['stand']['positionen'], 'gruppe', 'mitgliedschaft_id'),
            array_column($nachher['stand']['positionen'], 'gruppe', 'mitgliedschaft_id'));
    }

    #[Test]
    public function seite_zeigt_vorschau_und_fuehrt_nur_mit_recht_aus(): void
    {
        Filament::setCurrentPanel('verwaltung');
        [, $a] = $this->mitglied('Seitentest');
        $this->vereinbaren($a, ['jahresbetrag' => '36.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        $this->mitglied('Ohnevereinbarung');

        // Der Vorstand sieht alle Schritte, darf den Lauf aber nicht ausführen
        $this->anmelden(Rolle::Vorstand);
        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027])
            ->assertSee('Beitragsjahr 01.01.2027 bis 31.12.2027')
            ->assertSee('Beitragsmodell')
            ->assertSee('1. Grundlagen');
        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'liste'])
            ->assertSee('Vorschau, gerechnet')
            ->assertSee('Abstimmsumme: 2 Mitgliedschaften')
            ->assertSee('keine Beitragsvereinbarung am 01.01.2027');
        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'ausfuehren'])
            ->assertActionDisabled(TestAction::make('ausfuehren')->table());

        // Die Mitgliederverwaltung sieht keine Beträge
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->get(Beitragslaufseite::getUrl(['beitragsart' => $this->art, 'jahr' => 2027]))->assertForbidden();

        $this->anmelden(Rolle::Kasse);
        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'liste'])
            ->set('gruppe', 'problemfall')
            ->assertDontSee('36,00 €, fällig');
        // Ein Problemfall ist offen: ausführen nur mit Begründung
        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'ausfuehren'])
            ->assertSee('1 Problemfälle sind noch offen')
            ->callAction(TestAction::make('ausfuehren')->table(), ['kommentar' => ''])
            ->assertHasFormErrors(['kommentar' => 'required']);
        $this->assertSame(0, DB::table('forderung')->count());
        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'ausfuehren'])
            ->callAction(TestAction::make('ausfuehren')->table(), ['kommentar' => 'Vereinbarung folgt nach Rücksprache (Test)'])
            ->assertNotified('Beitragslauf ausgeführt')
            ->assertSee('Die Zahlen sind die gespeicherte Momentaufnahme')
            ->assertActionHidden(TestAction::make('ausfuehren')->table());
        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'liste'])
            ->assertSee('Angezeigt wird die gespeicherte Momentaufnahme')
            ->assertSee('36,00 €, fällig 01.12.2027');
        $this->assertSame(1, DB::table('forderung')->count());
    }

    #[Test]
    public function pruefliste_beitrag_nicht_erhebbar_auf_der_startseite(): void
    {
        [, $a] = $this->mitglied('Ordentlich');
        $this->vereinbaren($a, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        $this->mitglied('Ohnevereinbarung');
        [, $c] = $this->mitglied('Ohnemandat');
        $this->vereinbaren($c, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift']);
        $jahr = (int) now()->format('Y');

        $this->anmelden(Rolle::Kasse);
        $titel = "Beitrag nicht erhebbar (Testbeitrag {$jahr})";
        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(2, $liste[$titel]['anzahl']);
        $this->assertStringContainsString('schritt=pruefen', $liste[$titel]['url']);

        // Ist das Jahr erhoben, zeigt die Liste das nächste
        $this->lauf->ausfuehren((int) auth()->id(), $this->art, $jahr);
        $this->assertSame($jahr + 1, $this->lauf->naechstesJahr($this->art));
        $this->assertArrayHasKey('Beitrag nicht erhebbar (Testbeitrag '.($jahr + 1).')', array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel'));

        // Ohne Leserecht auf Beträge keine Liste
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->assertSame([], array_filter(array_column(Arbeitslisten::fuer((int) auth()->id()), 'titel'), fn (string $t): bool => str_starts_with($t, 'Beitrag nicht erhebbar')));
    }

    #[Test]
    public function storno_mit_gutschriften_und_neuer_lauf(): void
    {
        [, $a] = $this->mitglied('Storno');
        $this->vereinbaren($a, ['jahresbetrag' => '60.00', 'rhythmus' => 'vierteljaehrlich', 'zahlweise' => 'ueberweisung']);
        $user = $this->mitZweitemFaktor($this->konto('Kasse'))->id;
        $erster = $this->lauf->ausfuehren($user, $this->art, 2027);

        try {
            $this->lauf->stornieren($user, $erster, '  ');
            $this->fail('Storno ohne Grund');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('braucht einen Grund', $e->getMessage());
        }

        $this->assertSame(4, $this->lauf->stornieren($user, $erster, 'falscher Betrag (Test)'));
        $this->assertSame(['15.00', '15.00', '15.00', '15.00'], DB::table('gutschrift')->orderBy('id')->pluck('betrag')->all());
        $this->assertSame('Storno Beitragslauf: falscher Betrag (Test)', DB::table('gutschrift')->value('grund'));
        $this->assertSame('Korrektur', DB::table('aenderungsprotokoll')->where('tabelle', 'beitragslauf')->where('aktion', 'UPDATE')->value('aenderungsart'));
        $this->assertNull($this->lauf->ausgefuehrt($this->art, 2027));

        // Zweimal stornieren geht nicht, und eine Gutschrift ist nie höher als der offene Betrag
        try {
            $this->lauf->stornieren($user, $erster, 'noch einmal (Test)');
            $this->fail('Doppelter Storno');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('schon storniert', $e->getMessage());
        }
        try {
            DB::transaction(fn () => DB::table('gutschrift')->insert([
                'forderung_id' => DB::table('forderung')->value('id'), 'betrag' => '0.01', 'grund' => 'Test', 'erstellt_von' => $user,
            ]));
            $this->fail('Gutschrift über die Forderung hinaus');
        } catch (QueryException $e) {
            $this->assertStringContainsString('nur noch 0.00 € offen', $e->getMessage());
        }

        // Nach dem Storno wird neu gerechnet; der alte Lauf bleibt sichtbar
        $this->vereinbarungen->aendern((int) DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $a)->value('id'), '2027-01-01', ['jahresbetrag' => '48.00']);
        $zweiter = $this->lauf->ausfuehren($user, $this->art, 2027);
        $this->assertSame($zweiter, $this->lauf->ausgefuehrt($this->art, 2027));
        $this->assertSame('48.00', DB::table('beitragslauf')->where('id', $zweiter)->value('summe'));
        $this->assertSame(2, DB::table('beitragslauf')->count());

        // Die Datenbank lässt keinen zweiten, nicht stornierten Lauf zu, auch am Dienst vorbei
        try {
            DB::transaction(fn () => DB::insert("insert into beitragslauf (beitragsart_id, beitragsjahr, zeitraum, ausgefuehrt_von, parameter, anzahl_mitgliedschaften, anzahl_forderungen, summe)
                values (?, 2027, '[2027-01-01,2028-01-01)', ?, '{}', 0, 0, 0)", [$this->art, $user]));
            $this->fail('Zweiter Lauf am Dienst vorbei');
        } catch (QueryException $e) {
            $this->assertStringContainsString('nicht storniert', $e->getMessage());
        }
    }

    #[Test]
    public function storno_in_der_oberflaeche(): void
    {
        Filament::setCurrentPanel('verwaltung');
        [, $a] = $this->mitglied('Seitenstorno');
        $this->vereinbaren($a, ['jahresbetrag' => '36.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        $this->anmelden(Rolle::Kasse);
        app(Beitragslauf::class)->ausfuehren((int) auth()->id(), $this->art, 2027);

        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'ausfuehren'])
            ->callAction(TestAction::make('stornieren')->table(), ['grund' => 'Mindestbeitrag war falsch (Test)'])
            ->assertNotified('Beitragslauf storniert')
            ->assertSee('Vorschau, gerechnet')
            ->assertActionVisible(TestAction::make('ausfuehren')->table());
        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'liste'])
            ->assertSee('(„Mindestbeitrag war falsch (Test)“)', false);
        $this->assertSame(1, DB::table('gutschrift')->count());
    }

    #[Test]
    public function mitgliedskonto_zeigt_forderungen_gutschriften_und_saldo(): void
    {
        Filament::setCurrentPanel('verwaltung');
        [$pa, $a] = $this->mitglied('Kontoinhaberin');
        $this->vereinbaren($a, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        // ein zweites Mitglied hat sein eigenes Konto; die Forderung steht nur dort
        [$pk, $k] = $this->mitglied('Kind');
        $this->vereinbaren($k, ['jahresbetrag' => '12.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);
        $user = $this->mitZweitemFaktor($this->konto('Kasse'))->id;
        $lauf = $this->lauf->ausfuehren($user, $this->art, 2026);

        $konto = app(Mitgliedskonto::class)->fuerPartner($pa, '2026-06-01');
        $this->assertSame(['24.00', '0.00', '24.00'], [$konto['summe'], $konto['gutschriften'], $konto['saldo']]);
        $kind = app(Mitgliedskonto::class)->fuerPartner($pk, '2026-06-01');
        $this->assertCount(1, $kind['forderungen']);
        $this->assertSame('12.00', $kind['saldo']);

        $this->lauf->stornieren($user, $lauf, 'falsches Jahr (Test)');
        $konto = app(Mitgliedskonto::class)->fuerPartner($pa, '2026-06-01');
        $this->assertSame(['24.00', '24.00', '0.00'], [$konto['summe'], $konto['gutschriften'], $konto['saldo']]);
        $this->assertSame(['Storno Beitragslauf: falsches Jahr (Test)'], $konto['forderungen'][0]['gutschriftgruende']);

        // Partneransicht: Kasse sieht das Konto, die Mitgliederverwaltung nicht
        $this->anmelden(Rolle::Kasse);
        $this->get(PartnerAnsicht::getUrl(['partner' => $pa]))->assertOk()->assertSee('Mitgliedskonto')->assertSee('Testbeitrag 2026');
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $this->get(PartnerAnsicht::getUrl(['partner' => $pa]))->assertOk()->assertDontSee('Mitgliedskonto');
    }

    #[Test]
    public function assistent_prueft_bietet_mandat_an_und_fuehrt_erst_danach_ohne_begruendung_aus(): void
    {
        Filament::setCurrentPanel('verwaltung');
        // Lastschrift vereinbart, das Mandat liegt beim Partner, steht aber nicht in der Vereinbarung
        [$p, $m] = $this->mitglied('Mandatlos');
        $this->vereinbaren($m, ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift']);
        $mandat = $this->mandat($p, 'DE89370400440532013000');
        $referenz = (string) DB::table('sepa_mandat')->where('id', $mandat)->value('mandatsreferenz');

        $pruefung = app(Beitragslaufpruefung::class);
        $punkte = array_column($pruefung->pruefen($this->art, 2027)['punkte'], null, 'schluessel');
        $this->assertSame(['problem', 1], [$punkte['ohne_mandat']['stufe'], $punkte['ohne_mandat']['anzahl']]);
        $this->assertSame('ok', $punkte['vereinbarung']['stufe']);
        $this->assertSame('ok', $punkte['lauf']['stufe']);

        // Zuordnen ändert die Vereinbarung: Kasse und Mitgliederverwaltung in einer Person (Rollen frei kombinierbar)
        $this->anmelden(Rolle::Kasse, Rolle::Mitgliederverwaltung);
        try {
            $pruefung->ausfuehren((int) auth()->id(), $this->art, 2027);
            $this->fail('Ohne Begründung darf der Lauf mit offenen Problemfällen nicht laufen.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('noch 1 Problemfälle offen', $e->getMessage());
        }

        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'pruefen'])
            ->assertSee('Lastschrift, aber kein Mandat in der Beitragsvereinbarung')
            ->assertSee("Beim Mitglied liegt Mandat {$referenz} vor")
            ->assertActionVisible(TestAction::make('beheben')->table($m))
            ->callAction(TestAction::make('mandatZuordnen')->table($m))
            ->assertNotified('Mandat zugeordnet')
            ->assertSee('Keine Problemfälle');

        // Die Vereinbarung trägt das Mandat ab Beginn des Beitragsjahres; davor bleibt sie, wie sie war
        $vereinbarung = (int) DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $m)->value('id');
        $this->assertSame($mandat, (int) $this->vereinbarungen->am($vereinbarung, '2027-01-01')?->sepa_mandat_id);
        $this->assertNull($this->vereinbarungen->am($vereinbarung, '2026-06-01')?->sepa_mandat_id);

        $lauf = $pruefung->ausfuehren((int) auth()->id(), $this->art, 2027);
        $this->assertSame($mandat, (int) DB::table('forderung')->where('beitragslauf_id', $lauf)->value('sepa_mandat_id'));
        $punkte = array_column($pruefung->pruefen($this->art, 2027, mitKlaerungen: false)['punkte'], null, 'schluessel');
        $this->assertSame('sperre', $punkte['lauf']['stufe']);
    }

    #[Test]
    public function beheben_links_oeffnen_den_passenden_dialog(): void
    {
        Filament::setCurrentPanel('verwaltung');
        [$p, $m] = $this->mitglied('Ohnevereinbarung');
        // Die Dialoge ändern Mitgliedsdaten: Kasse und Mitgliederverwaltung in einer Person
        $this->anmelden(Rolle::Kasse, Rolle::Mitgliederverwaltung, Rolle::Vorsitz);

        $query = ['beitragsart' => $this->art, 'stichtag' => '2027-01-01', 'tableAction' => 'vereinbaren', 'tableActionRecord' => $m];
        Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'pruefen'])
            ->assertSee('Beitrag vereinbaren')
            ->assertActionHasUrl(TestAction::make('beheben')->table($m), Beitragsvereinbarungsliste::getUrl($query));

        // Der Link öffnet den Dialog „Vereinbaren“ der Mitgliedschaft
        Livewire::withQueryParams($query)->test(Beitragsvereinbarungsliste::class)
            ->call('loadTable')->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'vereinbaren')->assertSet('mountedActions.0.context.recordKey', (string) $m);

        // Fehlt die Mitgliedsart oder der Satz, führen die Links in die Partneransicht bzw. zu den Beitragssätzen
        Livewire::withQueryParams(['partner' => $p, 'action' => 'schritt', 'actionArguments' => ['mitgliedschaft' => $m, 'schritt' => 'art', 'ab' => '2027-01-01']])
            ->test(PartnerAnsicht::class)->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'schritt')
            ->assertSchemaStateSet(['ab' => '2027-01-01']);
        Livewire::withQueryParams(['tableAction' => 'festlegen', 'tableActionArguments' => ['beitragsart_id' => $this->art, 'mitgliedsart_id' => $this->mitgliedsart, 'ab' => '2027-01-01']])
            ->test(Beitragssatzliste::class)->call('loadTable')->call('mountDefaultActions')
            ->assertSet('mountedActions.0.name', 'festlegen')
            ->assertSchemaStateSet(['beitragsart_id' => $this->art, 'mitgliedsart_id' => $this->mitgliedsart, 'ab' => '2027-01-01']);
    }

    #[Test]
    public function pruefschritt_nennt_den_grund_des_mandats_und_bietet_bitte_und_ueberweisung_an(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->travelTo('2026-12-08 10:00');
        $mandate = app(Mandate::class);
        $lastschrift = fn (int $mandat): array => ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandat];
        // Mit Anschrift, damit die Bitte als Brief gehen kann
        $mitglied = function (string $nachname): array {
            $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Test', 'nachname' => $nachname],
                anschrift: ['strasse' => 'Testweg 3', 'plz' => '68159', 'ort' => 'Mannheim']);

            return [$partner, app(Mitgliederverwaltung::class)->aufnehmen($partner, '2026-01-01', $this->mitgliedsart)];
        };

        // Gesperrt nach Rücklastschrift, widerrufen und (36 Monate ohne Lastschrift) verfallen; Daten erfunden
        [$pa, $a] = $mitglied('Rueck');
        $mandatA = $this->mandat($pa, 'DE89370400440532013000');
        $this->vereinbaren($a, $lastschrift($mandatA));
        $mandate->sperren($mandatA, '2026-10-01', 'Rücklastschrift AC04: Konto erloschen', 'Test');
        [$pb, $b] = $mitglied('Widerruf');
        $mandatB = $this->mandat($pb, 'DE12500105170648489890');
        $this->vereinbaren($b, $lastschrift($mandatB));
        $mandate->widerrufen($mandatB, '2026-11-01', 'Widerruf per Schreiben (Test)', 'Test');
        [$pc, $c] = $mitglied('Verfall');
        $konto = app(Bankverbindungen::class)->anlegen($pc, '2020-01-01', 'Test Kontoinhaber', 'DE02120300000000202051');
        $mandatC = $mandate->erteilen($pc, $konto, '2020-01-01', 'Beitrittserklärung (Test)');
        $this->vereinbaren($c, $lastschrift($mandatC));
        $mandate->verfallVermerken('2026-12-08');

        $v = $this->lauf->vorschau($this->art, 2027);
        $this->assertSame(['gesperrt', 'widerrufen', 'verfallen'], [self::position($v, $a)['mandatsstand'], self::position($v, $b)['mandatsstand'], self::position($v, $c)['mandatsstand']]);
        $details = app(Beitragslaufpruefung::class)->mandatsdetails($v['positionen']);
        $this->assertSame('gesperrt_ruecklastschrift', $details[$a]['stand']);
        $this->assertSame('Gesperrt seit 01.10.2026: Rücklastschrift AC04: Konto erloschen', $details[$a]['text']);
        $this->assertSame([true, false, true], [$details[$a]['erbittbar'], $details[$b]['erbittbar'], $details[$c]['erbittbar']], 'widerrufen: keine Bitte (8.2)');
        $this->assertStringContainsString('Verfallen seit 01.01.2023', $details[$c]['text']);

        // Bitte an alle markierten: Widerrufene bleiben aus, wer schon gebeten wurde, beim zweiten Mal auch
        $this->anmelden(Rolle::Kasse, Rolle::Mitgliederverwaltung, Rolle::Schriftfuehrung);
        app(Mustertexte::class)->uebernehmen(['mandat_erbitten'], '2026-01-01');
        foreach (['verein.name' => 'Testverein e. V.', 'lastschrift.glaeubiger_id' => 'DE98ZZZ09999999999', 'lastschrift.name_bei_bank' => 'Testverein'] as $schluessel => $wert) {
            app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Satzung (Test)', kommentar: 'Test', heute: '2020-01-01');
        }
        $seite = fn () => Livewire::test(Beitragslaufseite::class, ['beitragsart' => $this->art, 'jahr' => 2027, 'schritt' => 'pruefen']);
        $seite()->assertSee('gesperrt nach Rücklastschrift')->assertSee('widerrufen')->assertSee('verfallen')
            ->assertActionVisible(TestAction::make('mandatErbitten')->table($a))
            ->assertActionHidden(TestAction::make('mandatErbitten')->table($b))
            ->assertActionVisible(TestAction::make('alleMandatErbitten')->table()->bulk())
            ->assertActionEnabled(TestAction::make('alleMandatErbitten')->table()->bulk())
            ->selectTableRecords([$a, $b])
            ->callAction(TestAction::make('alleMandatErbitten')->table()->bulk())
            ->assertNotified('1 Bitte in den Ausgang gelegt');
        $this->assertSame(1, DB::table('nachricht')->where(['partner_id' => $pa, 'zweck' => Mandatsbitten::ZWECK])->count());
        $this->assertSame(0, DB::table('nachricht')->where(['partner_id' => $pb, 'zweck' => Mandatsbitten::ZWECK])->count());
        // erzeugt_am setzt die Datenbank (echter Tag, nicht die Testzeit)
        $seite()->assertSee('neues Mandat erbeten am '.DB::scalar("select to_char(current_date, 'DD.MM.YYYY')").' (wartet im Ausgang)')
            ->selectTableRecords([$a])->callAction(TestAction::make('alleMandatErbitten')->table()->bulk())
            ->assertNotified('Nichts in den Ausgang gelegt');

        // Auf Überweisung ab Beitragsjahr: 2026 bleibt Lastschrift, die Problemfälle sind gelöst, das Mandat bleibt gesperrt
        $seite()->selectTableRecords([$a, $b])
            ->callAction(TestAction::make('alleAufUeberweisung')->table()->bulk(), ['begruendung' => 'Mandat nicht nutzbar (Test)'])
            ->assertNotified('2 Vereinbarungen auf Überweisung umgestellt');
        $vereinbarung = (int) DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $a)->value('id');
        $this->assertSame(['ueberweisung', null], [$this->vereinbarungen->am($vereinbarung, '2027-01-01')?->zahlweise, $this->vereinbarungen->am($vereinbarung, '2027-01-01')?->sepa_mandat_id]);
        $this->assertSame('lastschrift', $this->vereinbarungen->am($vereinbarung, '2026-06-01')?->zahlweise);
        $this->assertSame('gesperrt', DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $mandatA)->whereRaw("gueltig @> '2027-01-01'::date")->value('status'));
        $v = $this->lauf->vorschau($this->art, 2027);
        $this->assertSame(['ueberweisung', 'ueberweisung', 'problemfall'], [self::position($v, $a)['gruppe'], self::position($v, $b)['gruppe'], self::position($v, $c)['gruppe']]);
        $this->assertSame('Mandat nicht nutzbar (Test)', DB::table('aenderungsprotokoll')->where('tabelle', 'beitragsvereinbarung_zustand')->orderByDesc('lfd_nr')->value('kommentar'));
    }
}

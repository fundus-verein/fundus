<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Mitglieder\Ausschlussverfahren;
use App\Mitglieder\Kuendigungsrechner;
use App\Mitglieder\Mitgliederauskunft;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\MitgliedschaftNichtMoeglich;
use App\Mitglieder\Mitgliedsnummer;
use App\Mitglieder\Status;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Mitgliedschaft: Lebenszyklus, Kündigungsfrist, Mitgliedsart, Nummer (Fachkonzept 5.4.2, 6.1–6.3) */
final class MitgliederverwaltungTest extends TestCase
{
    use DatabaseTransactions;

    private Mitgliederverwaltung $mitglieder;

    private Mitgliederauskunft $auskunft;

    private int $ordentlich;

    protected function setUp(): void
    {
        parent::setUp();

        // Uhr festhalten: Die Tests arbeiten mit festen Daten rund um den 1.1.2027. Ohne feste Uhr werden sie rot,
        // sobald diese mehr als 30 Tage zurückliegen (Begründungspflicht bei Rückwirkung, Fachkonzept 3.8).
        $this->travelTo('2026-12-15 10:00');
        $this->mitglieder = app(Mitgliederverwaltung::class);
        $this->auskunft = app(Mitgliederauskunft::class);
        $this->ordentlich = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Test ordentlich', stimmberechtigt: true, beitragspflichtig: true);
    }

    private function person(string $nachname = 'Lang'): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Eva', 'nachname' => $nachname]);
    }

    private function statusAm(int $id, string $tag): ?Status
    {
        return $this->auskunft->statusAm($id, $tag);
    }

    /** Satzungswerte festlegen (mit Grundlage, wie es der Parameter verlangt) */
    private function satzung(string $schluessel, mixed $wert): void
    {
        app(Vereinsparameter::class)->festlegen($schluessel, '2020-01-01', $wert, grundlage: 'Satzung § 5', kommentar: 'Test', heute: '2020-01-01');
    }

    #[Test]
    public function aufnehmen_vergibt_eine_nummer_und_startet_aktiv(): void
    {
        $id = $this->mitglieder->aufnehmen($this->person(), '2026-03-01', $this->ordentlich);

        $this->assertNull($this->statusAm($id, '2026-02-28'));
        $this->assertSame(Status::Aktiv, $this->statusAm($id, '2026-03-01'));
        $nummer = (int) DB::scalar('select mitgliedsnummer from mitgliedschaft where id = ?', [$id]);
        $this->assertGreaterThan(0, $nummer);
        $this->assertSame('Test ordentlich', $this->auskunft->artverlauf($id)[0]->bezeichnung);
    }

    #[Test]
    public function antrag_annehmen_oder_ablehnen(): void
    {
        $a = $this->mitglieder->aufnehmen($this->person('A'), '2026-03-01', $this->ordentlich, nurBeantragt: true);
        $b = $this->mitglieder->aufnehmen($this->person('B'), '2026-03-01', $this->ordentlich, nurBeantragt: true);

        $this->mitglieder->annehmen($a, '2026-03-15', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->mitglieder->ablehnen($b, '2026-03-15', bezug: 'Mail vom 14.03.', kommentar: 'Rückwirkend nachgetragen (Test)');

        $this->assertSame(['beantragt', 'aktiv'], array_column($this->auskunft->statusverlauf($a), 'status'));
        $this->assertSame(Status::Abgelehnt, $this->statusAm($b, '2026-04-01'));

        // Abgelehnt ist endgültig
        $this->expectException(MitgliedschaftNichtMoeglich::class);
        $this->mitglieder->annehmen($b, '2026-04-01');
    }

    #[Test]
    public function ruhen_und_wieder_aktiv(): void
    {
        $id = $this->mitglieder->aufnehmen($this->person(), '2026-01-01', $this->ordentlich);
        $this->mitglieder->ruhenLassen($id, '2026-04-01', bezug: 'Auslandsjahr', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->mitglieder->reaktivieren($id, '2026-10-01', kommentar: 'Rückwirkend nachgetragen (Test)');

        $this->assertSame(['aktiv', 'ruhend', 'aktiv'], array_column($this->auskunft->statusverlauf($id), 'status'));
        $this->assertSame('Auslandsjahr', $this->auskunft->statusverlauf($id)[1]->bezug);
    }

    /**
     * Fristrechnung nach §§ 187, 188 BGB, siehe Kuendigungsrechner.
     * Spalten: Frist in Monaten, Termin, Beginn des Geschäftsjahres, Eingang, erwartet „beendet ab“
     *
     * @return array<string, array{int, string, string, string, string}>
     */
    public static function fristen(): array
    {
        return [
            '3 Monate zum Jahresende, rechtzeitig' => [3, 'geschaeftsjahresende', '01-01', '2026-09-30', '2027-01-01'],
            '3 Monate zum Jahresende, einen Tag zu spät' => [3, 'geschaeftsjahresende', '01-01', '2026-10-01', '2028-01-01'],
            'Geschäftsjahr ab August (Schuljahr)' => [3, 'geschaeftsjahresende', '08-01', '2026-03-15', '2026-08-01'],
            'Geschäftsjahr ab August, zu spät' => [3, 'geschaeftsjahresende', '08-01', '2026-05-02', '2027-08-01'],
            '1 Monat zum Monatsende' => [1, 'monatsende', '01-01', '2026-03-10', '2026-05-01'],
            '1 Monat zum Monatsende, Fristende am Monatsletzten' => [1, 'monatsende', '01-01', '2026-02-28', '2026-04-01'],
            'Monatsende ohne Folgetag (30.11. + 3 Monate)' => [3, 'monatsende', '01-01', '2026-11-30', '2027-03-01'],
            'zum Quartalsende' => [1, 'quartalsende', '01-01', '2026-05-20', '2026-07-01'],
            'jederzeit ohne Frist' => [0, 'jederzeit', '01-01', '2026-05-20', '2026-05-21'],
        ];
    }

    #[Test]
    #[DataProvider('fristen')]
    public function kuendigung_wirkt_zum_naechsten_termin_nach_der_frist(int $monate, string $termin, string $gjBeginn, string $eingang, string $erwartet): void
    {
        $this->satzung('mitgliedschaft.kuendigungsfrist_monate', $monate);
        $this->satzung('mitgliedschaft.kuendigungstermin', $termin);
        $this->satzung('verein.geschaeftsjahr_beginn', $gjBeginn);

        $this->assertSame($erwartet, app(Kuendigungsrechner::class)->beendetAb($eingang));
    }

    #[Test]
    public function kuendigung_trennt_eingang_und_wirksamkeit(): void
    {
        $this->satzung('mitgliedschaft.kuendigungsfrist_monate', 3);
        $this->satzung('mitgliedschaft.kuendigungstermin', 'geschaeftsjahresende');
        $id = $this->mitglieder->aufnehmen($this->person(), '2020-01-01', $this->ordentlich);

        $ab = $this->mitglieder->kuendigen($id, '2026-09-12', bezug: 'Brief vom 10.09.2026');

        $this->assertSame('2027-01-01', $ab);
        $this->assertSame(Status::Aktiv, $this->statusAm($id, '2026-12-31'));
        $this->assertSame(Status::Beendet, $this->statusAm($id, '2027-01-01'));
        $beendet = $this->auskunft->statusverlauf($id)[1];
        $this->assertSame('kuendigung', $beendet->beendigungsgrund);
        $this->assertSame('2026-09-12', $beendet->eingang_am);
    }

    #[Test]
    public function frueherer_austritt_als_die_satzung_braucht_einen_kommentar_ausser_zum_ende_des_laufenden_gj(): void
    {
        $this->satzung('mitgliedschaft.kuendigungsfrist_monate', 3);
        $this->satzung('mitgliedschaft.kuendigungstermin', 'geschaeftsjahresende');
        $id = $this->mitglieder->aufnehmen($this->person(), '2020-01-01', $this->ordentlich);

        // Ein früherer Tag, der nicht das Ende des laufenden Geschäftsjahres ist, braucht weiter einen Kommentar
        try {
            $this->mitglieder->kuendigen($id, '2026-11-02', beendetAb: '2027-07-01');
            $this->fail('Früherer Austritt ohne Kommentar hätte scheitern müssen');
        } catch (MitgliedschaftNichtMoeglich $e) {
            $this->assertStringContainsString('01.01.2028', $e->getMessage());
        }

        $this->mitglieder->kuendigen($id, '2026-11-02', beendetAb: '2027-07-01', kommentar: 'Vorstand stimmt zu (Mail 03.11.)');
        $this->assertSame(Status::Beendet, $this->statusAm($id, '2027-07-01'));
    }

    #[Test]
    public function ruhen_vor_einer_erfassten_kuendigung_laesst_die_kuendigung_stehen(): void
    {
        $this->satzung('mitgliedschaft.kuendigungsfrist_monate', 0);
        $this->satzung('mitgliedschaft.kuendigungstermin', 'geschaeftsjahresende');
        $id = $this->mitglieder->aufnehmen($this->person(), '2026-01-01', $this->ordentlich);
        $this->mitglieder->kuendigen($id, '2026-06-01');          // beendet ab 01.01.2027

        $this->mitglieder->ruhenLassen($id, '2026-09-01', kommentar: 'Rückwirkend nachgetragen (Test)');

        $this->assertSame(['aktiv', 'ruhend', 'beendet'], array_column($this->auskunft->statusverlauf($id), 'status'));
        $this->assertSame('2027-01-01', $this->auskunft->statusverlauf($id)[1]->bis);
    }

    #[Test]
    public function tod_beendet_ab_dem_folgetag(): void
    {
        $id = $this->mitglieder->aufnehmen($this->person(), '2020-01-01', $this->ordentlich);
        $this->mitglieder->verstorben($id, '2026-05-17', kommentar: 'Rückwirkend nachgetragen (Test)');

        $this->assertSame(Status::Aktiv, $this->statusAm($id, '2026-05-17'));
        $this->assertSame(Status::Beendet, $this->statusAm($id, '2026-05-18'));
        $this->assertSame('tod', $this->auskunft->statusverlauf($id)[1]->beendigungsgrund);

        // Mit der Mitgliedschaft endet auch die Zuordnung zur Mitgliedsart
        $this->assertSame('2026-05-18', $this->auskunft->artverlauf($id)[0]->bis);
    }

    #[Test]
    public function streichung_nur_wenn_die_satzung_sie_vorsieht(): void
    {
        $id = $this->mitglieder->aufnehmen($this->person(), '2020-01-01', $this->ordentlich);

        try {
            $this->mitglieder->streichen($id, '2026-06-01', 'Mahnung vom 01.03.2026');
            $this->fail('Streichung ohne Satzungsgrundlage hätte scheitern müssen');
        } catch (MitgliedschaftNichtMoeglich) {
        }

        $this->satzung('mitgliedschaft.streichung_erlaubt', true);
        $this->mitglieder->streichen($id, '2026-06-01', 'Mahnung vom 01.03.2026', kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->assertSame(Status::Beendet, $this->statusAm($id, '2026-06-01'));
    }

    #[Test]
    public function ausschluss_geht_erst_mit_beschluss_und_anhoerung(): void
    {
        $this->expectException(MitgliedschaftNichtMoeglich::class);
        $this->expectExceptionMessage('kein Ausschlussverfahren');
        $id = $this->mitglieder->aufnehmen($this->person(), '2020-01-01', $this->ordentlich);
        app(Ausschlussverfahren::class)->beschliessen($id, 1, '2026-06-01');
    }

    #[Test]
    public function zwei_laufende_mitgliedschaften_verhindert_die_datenbank(): void
    {
        $partner = $this->person();
        $erste = $this->mitglieder->aufnehmen($partner, '2020-01-01', $this->ordentlich);

        try {
            $this->mitglieder->aufnehmen($partner, '2026-01-01', $this->ordentlich);
            $this->fail('Zweite laufende Mitgliedschaft hätte scheitern müssen');
        } catch (QueryException $e) {
            $this->assertSame('23P01', $e->getCode());
        }

        // Nach dem Ende ist ein Wiedereintritt eine neue Mitgliedschaft; die alte bleibt, wie sie war
        $this->mitglieder->verstorben($erste, '2025-12-31', kommentar: 'Rückwirkend nachgetragen (Test)');   // nur als einfaches Ende
        $zweite = $this->mitglieder->aufnehmen($partner, '2026-01-01', $this->ordentlich);
        $this->assertNotSame($erste, $zweite);
        $this->assertCount(2, $this->auskunft->mitgliedschaften($partner));
    }

    #[Test]
    public function mitgliedsart_wechseln_und_nur_fuer_den_passenden_partnertyp(): void
    {
        $arten = app(Mitgliedsarten::class);
        $ermaessigt = $arten->anlegen('2020-01-01', 'Test ermäßigt', stimmberechtigt: true, beitragspflichtig: true, nachweisErforderlich: true);
        $ehren = $arten->anlegen('2020-01-01', 'Test Ehrenmitglied', stimmberechtigt: true, beitragspflichtig: false, erlaubtFuer: 'person');

        $id = $this->mitglieder->aufnehmen($this->person(), '2026-01-01', $ermaessigt);
        $this->mitglieder->artWechseln($id, '2026-09-01', $this->ordentlich, kommentar: 'Rückwirkend nachgetragen (Test)');
        $this->assertSame(['Test ermäßigt', 'Test ordentlich'], array_column($this->auskunft->artverlauf($id), 'bezeichnung'));

        $firma = app(Partnerverwaltung::class)->organisationAnlegen('2020-01-01', ['name' => 'Testfirma Mitglied GmbH']);
        $this->expectException(MitgliedschaftNichtMoeglich::class);
        $this->expectExceptionMessage('nur für Personen');
        $this->mitglieder->aufnehmen($firma, '2026-01-01', $ehren);
    }

    #[Test]
    public function import_behaelt_die_alte_nummer_und_neue_beginnen_darueber(): void
    {
        $alt = (int) DB::scalar('select coalesce(max(mitgliedsnummer), 0) from mitgliedschaft') + 5000;
        $this->mitglieder->aufnehmen($this->person('Alt'), '2020-04-01', $this->ordentlich, mitgliedsnummer: $alt, quelle: Quelle::Import);
        $neu = $this->mitglieder->aufnehmen($this->person('Neu'), '2026-04-01', $this->ordentlich);

        $this->assertGreaterThan($alt, (int) DB::scalar('select mitgliedsnummer from mitgliedschaft where id = ?', [$neu]));
    }

    #[Test]
    public function nummernformat_aus_dem_vereinsparameter(): void
    {
        $this->assertSame('42', Mitgliedsnummer::formatieren('{nummer}', 42));
        $this->assertSame('M-00042', Mitgliedsnummer::formatieren('M-{nummer:5}', 42));

        $this->satzung('mitgliedschaft.nummer_format', 'FV{nummer:4}');
        $this->assertSame('FV0007', app(Mitgliedsnummer::class)->anzeigen(7, '2026-01-01'));
    }

    #[Test]
    public function jeder_schritt_steht_im_aenderungsprotokoll(): void
    {
        $id = $this->mitglieder->aufnehmen($this->person(), '2026-01-01', $this->ordentlich);
        $this->mitglieder->ruhenLassen($id, '2026-04-01', kommentar: 'Auslandsjahr');

        $vorgaenge = DB::table('aenderungsprotokoll')->where('tabelle', 'mitgliedschaft_status')
            ->orderBy('lfd_nr')->pluck('vorgang')->all();
        $this->assertContains('Mitglied aufnehmen', $vorgaenge);
        $this->assertContains('Mitgliedschaft ruhen lassen', $vorgaenge);
    }
}

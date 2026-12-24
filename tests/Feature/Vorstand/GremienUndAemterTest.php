<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Aemter;
use App\Vorstand\Beschluesse;
use App\Vorstand\Besetzungen;
use App\Vorstand\Endegrund;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Vorstand\Gremienregeln;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Gremien, Ämter, Besetzung und Amtsfortführung (Fachkonzept 12.1, I7) */
final class GremienUndAemterTest extends TestCase
{
    use DatabaseTransactions;
    use MitMitgliedern;

    private int $vorstand;

    private int $mv;

    private int $vorsitz;

    private int $beisitz;

    protected function setUp(): void
    {
        parent::setUp();
        $gremien = app(Gremien::class);
        $this->vorstand = $gremien->anlegen(Gremienart::Vorstand, '2020-01-01', 'Vorstand', 'v');
        $this->mv = $gremien->anlegen(Gremienart::Mitgliederversammlung, '2020-01-01', 'Mitgliederversammlung', 'M');
        $aemter = app(Aemter::class);
        $this->vorsitz = $aemter->anlegen($this->vorstand, '2020-01-01', 'Vorsitz', vertretungsberechtigt: true, reihenfolge: 1);
        $this->beisitz = $aemter->anlegen($this->vorstand, '2020-01-01', 'Beisitz', vertretungsberechtigt: false, einzeln: false, reihenfolge: 9);
    }

    private function person(string $vorname, string $nachname): int
    {
        return $this->mitgliedAnlegen($vorname, $nachname);
    }

    private function fortfuehrung(bool $an): void
    {
        app(Vereinsparameter::class)->festlegen('vorstand.amtsfortfuehrung', '2020-01-01', $an, grundlage: 'Satzung § 9', kommentar: 'Test', heute: '2020-01-01');
    }

    #[Test]
    public function wer_war_am_stichtag_im_vorstand(): void
    {
        $anna = $this->person('Anna', 'Altvorsitz');
        $bea = $this->person('Bea', 'Beisitz');
        $b = app(Besetzungen::class);
        $b->besetzen($this->vorsitz, $anna, '2024-03-15', '2026-03-15');
        $b->besetzen($this->beisitz, $bea, '2024-03-15');

        $am = $b->am('2025-03-15', Gremienart::Vorstand);
        $this->assertSame(['Anna Altvorsitz', 'Bea Beisitz'], array_column($am, 'name'), 'nach Reihenfolge der Ämter');
        $this->assertTrue((bool) $am[0]->vertretungsberechtigt);
        $this->assertFalse((bool) $am[0]->bis_zur_neuwahl);
        $this->assertSame([], $b->am('2024-03-14', Gremienart::Vorstand), 'vor der Annahme der Wahl');
        $this->assertSame([], $b->am('2025-03-15', Gremienart::Mitgliederversammlung));
    }

    #[Test]
    public function amtsfortfuehrung_bis_die_nachfolge_beginnt(): void
    {
        $this->fortfuehrung(true);
        $anna = $this->person('Anna', 'Altvorsitz');
        $carl = $this->person('Carl', 'Neuvorsitz');
        $b = app(Besetzungen::class);
        $alt = $b->besetzen($this->vorsitz, $anna, '2024-03-15', '2026-03-15');

        // Amtszeit vorbei, Neuwahl noch nicht: im Amt bis zur Neuwahl
        $am = $b->am('2026-05-01', Gremienart::Vorstand);
        $this->assertSame('Anna Altvorsitz', $am[0]->name);
        $this->assertTrue((bool) $am[0]->bis_zur_neuwahl);

        // Carl nimmt die Wahl am 10.05.2026 an: Anna scheidet an diesem Tag aus
        $b->besetzen($this->vorsitz, $carl, '2026-05-10', '2028-05-10');
        $this->assertSame('Anna Altvorsitz', $b->am('2026-05-09', Gremienart::Vorstand)[0]->name);
        $this->assertSame(['Carl Neuvorsitz'], array_column($b->am('2026-05-10', Gremienart::Vorstand), 'name'));
        $ende = DB::selectOne('select upper(gueltig)::text as bis, ende_grund from amt_besetzung where id = ?', [$alt]);
        $this->assertSame('2026-05-10', $ende->bis);
        $this->assertSame(Endegrund::Nachfolge->value, $ende->ende_grund);
    }

    #[Test]
    public function ohne_amtsfortfuehrung_endet_das_amt_mit_der_amtszeit(): void
    {
        $this->fortfuehrung(false);
        $anna = $this->person('Anna', 'Altvorsitz');
        $b = app(Besetzungen::class);
        $b->besetzen($this->vorsitz, $anna, '2024-03-15', '2026-03-15');

        $this->assertCount(1, $b->am('2026-03-14', Gremienart::Vorstand));
        $this->assertSame([], $b->am('2026-03-15', Gremienart::Vorstand));
    }

    #[Test]
    public function ein_amt_fuer_eine_person_wird_nicht_doppelt_besetzt(): void
    {
        $b = app(Besetzungen::class);
        $b->besetzen($this->vorsitz, $this->person('Anna', 'Erste'), '2024-03-15', '2026-03-15');

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('darf nur eine Person haben (I7)');
        $b->besetzen($this->vorsitz, $this->person('Bert', 'Zweiter'), '2025-01-01');
    }

    #[Test]
    public function beisitz_darf_mehrere_personen_haben(): void
    {
        $b = app(Besetzungen::class);
        $b->besetzen($this->beisitz, $this->person('Bea', 'Eins'), '2024-03-15');
        $b->besetzen($this->beisitz, $this->person('Bodo', 'Zwei'), '2024-03-15');

        $this->assertCount(2, $b->am('2024-04-01', Gremienart::Vorstand));
    }

    #[Test]
    public function besetzung_nur_solange_das_amt_besteht(): void
    {
        $kasse = app(Aemter::class)->anlegen($this->vorstand, '2025-01-01', 'Kasse', vertretungsberechtigt: true);

        $this->expectException(\DomainException::class);
        app(Besetzungen::class)->besetzen($kasse, $this->person('Kai', 'Kasse'), '2024-06-01');
    }

    #[Test]
    public function amt_endet_nicht_unter_einer_laufenden_besetzung(): void
    {
        app(Besetzungen::class)->besetzen($this->beisitz, $this->person('Bea', 'Beisitz'), '2024-03-15');

        // Der Dienst lehnt ab, und die Datenbank würde es auch tun
        try {
            app(Aemter::class)->beenden($this->beisitz, '2025-01-01');
            $this->fail('Amt mit Besetzung beendet');
        } catch (\DomainException) {
        }

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('länger als das Amt besteht');
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Beendigung, Quelle::Verwaltung, 'Test');
            DB::update("update amt_zustand set gueltig = daterange(lower(gueltig), '2025-01-01') where amt_id = ?", [$this->beisitz]);
            Gremienregeln::jetztPruefen();
        });
    }

    #[Test]
    public function ruecktritt_beendet_die_amtsfuehrung(): void
    {
        $b = app(Besetzungen::class);
        $id = $b->besetzen($this->vorsitz, $this->person('Anna', 'Vorsitz'), '2024-03-15', '2026-03-15');
        $b->beenden($id, '2025-07-01', Endegrund::Ruecktritt, betreibtFundus: true, kommentar: 'Rückwirkend nachgetragen (Test)');

        $this->assertCount(1, $b->am('2025-06-30', Gremienart::Vorstand));
        $this->assertSame([], $b->am('2025-07-01', Gremienart::Vorstand));
        $uebergabe = DB::selectOne("select faellig_am::text as faellig from amtswechsel_aufgabe where amt_besetzung_id = ? and art = 'uebergabe_betrieb'", [$id]);
        $this->assertSame('2025-10-01', $uebergabe->faellig, 'Vorgabe 3 Monate (Übergaberegel 17.6)');
    }

    #[Test]
    public function nach_der_wahl_entsteht_die_checkliste(): void
    {
        $b = app(Besetzungen::class);
        $vorsitz = $b->besetzen($this->vorsitz, $this->person('Anna', 'Vorsitz'), '2026-03-15', '2028-03-15');
        $beisitz = $b->besetzen($this->beisitz, $this->person('Bea', 'Beisitz'), '2026-03-15');

        $arten = fn (int $id): array => DB::table('amtswechsel_aufgabe')->where('amt_besetzung_id', $id)->orderBy('id')->pluck('art')->all();
        $this->assertSame(['registeranmeldung', 'registereintragung', 'bankvollmachten', 'zugaenge', 'unterlagen'], $arten($vorsitz));
        $this->assertSame(['zugaenge', 'unterlagen'], $arten($beisitz), 'Beisitz steht nicht im Register');
        $this->assertSame('2026-03-29', DB::table('amtswechsel_aufgabe')->where('amt_besetzung_id', $vorsitz)->where('art', 'zugaenge')->value('faellig_am'));

        $offen = $b->offeneAufgaben();
        $aufgabe = (int) DB::table('amtswechsel_aufgabe')->where('amt_besetzung_id', $vorsitz)->where('art', 'registeranmeldung')->value('id');
        $b->aufgabeErledigen($aufgabe, 'erledigt', '2026-03-20', 'Notar Müller');
        $this->assertSame($offen - 1, $b->offeneAufgaben());
    }

    #[Test]
    public function beschluss_bekommt_eine_fortlaufende_nummer_je_gremium_und_jahr(): void
    {
        $s = app(Beschluesse::class);
        $a = $s->erfassen($this->mv, '2026-03-15', 'sitzung', 'Wahl: Vorsitz', 'Anna wird gewählt.', '23 Ja');
        $c = $s->erfassen($this->mv, '2026-03-15', 'sitzung', 'Wahl: Kasse', 'Kai wird gewählt.');
        $v = $s->erfassen($this->vorstand, '2026-04-01', 'umlauf', 'Schulgarten', 'Der Vorstand bewilligt …');
        $n = $s->erfassen($this->mv, '2027-03-01', 'sitzung', 'Entlastung', 'Der Vorstand wird entlastet.');

        $nummer = fn (int $id): string => (string) DB::table('beschluss')->where('id', $id)->value('nummer');
        $this->assertSame(['M-2026-001', 'M-2026-002', 'V-2026-001', 'M-2027-001'], [$nummer($a), $nummer($c), $nummer($v), $nummer($n)]);
    }

    #[Test]
    public function vorstand_gibt_es_nur_einmal(): void
    {
        $this->expectException(QueryException::class);
        app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Zweiter Vorstand', 'V2');
    }
}

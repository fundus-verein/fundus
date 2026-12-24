<?php

declare(strict_types=1);

namespace Tests\Feature\Ruecklagen;

use App\Berichte\Mittelverwendung;
use App\Berichte\Steuerauswertung;
use App\Berichte\Tabelle;
use App\Kassenbuch\Buchungen;
use App\Kassenbuch\Buchungsart;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Buchungszeile;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Projekte\Projektart;
use App\Projekte\Projekte;
use App\Ruecklagen\Bewegungsart;
use App\Ruecklagen\Ruecklagen;
use App\Ruecklagen\Ruecklagenart;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Rücklagen nach § 62 AO (Fachkonzept 10.9). Alle Daten sind erfunden. */
final class RuecklagenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Ruecklagen $ruecklagen;

    private int $gremium;

    private int $giro;

    /** @var array<string, int> */
    private array $kategorien = [];

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Kasse);
        $this->ruecklagen = app(Ruecklagen::class);
        $this->gremium = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Testvorstand', 'TV');
        app(Geschaeftsjahre::class)->anlegen(2027);
        app(Geschaeftsjahre::class)->anlegen(2028);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');
    }

    #[Test]
    public function bilden_aufloesen_und_stand(): void
    {
        $this->einnahme('2027-03-01', '5000.00', Sphaere::Ideell);
        $id = $this->ruecklagen->anlegen(Ruecklagenart::Zweck, 'Spielgeräte Pausenhof', 'Anschaffung neuer Spielgeräte', '2027-12-31', verwendungBis: '2029-06-30');

        $warnungen = $this->ruecklagen->bilden($id, '2027-12-31', '3000,00', $this->beschluss('2028-02-10'));
        $this->assertSame([], $warnungen);
        $this->assertSame('3000.00', $this->ruecklagen->stand($id, '2027-12-31'));
        $this->assertSame('0', $this->ruecklagen->stand($id, '2027-12-30'));

        $this->ruecklagen->aufloesen($id, Bewegungsart::AufloesungVerwendung, '2028-05-01', '1200', null, 'Rutsche bezahlt');
        $this->assertSame('1800.00', $this->ruecklagen->stand($id, '2028-12-31'));
        $this->assertSame(1800.0, $this->ruecklagen->gebunden('2028-12-31'));

        // Wegfall braucht einen Beschluss
        try {
            $this->ruecklagen->aufloesen($id, Bewegungsart::AufloesungWegfall, '2028-06-01', '100', null);
            $this->fail('Wegfall ohne Beschluss');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Beschluss', $e->getMessage());
        }

        // Mehr auflösen, als gebunden ist, verhindert die Datenbank
        try {
            $this->ruecklagen->aufloesen($id, Bewegungsart::AufloesungVerwendung, '2028-06-01', '2000', null);
            $this->fail('Negativer Stand');
        } catch (QueryException $e) {
            $this->assertStringContainsString('negativen Stand', $e->getMessage());
        }
        // … auch rückwirkend vor der Bildung
        $this->expectException(QueryException::class);
        $this->ruecklagen->aufloesen($id, Bewegungsart::AufloesungVerwendung, '2027-06-01', '10', null);
    }

    #[Test]
    public function zweckruecklage_braucht_zeitvorstellung_und_bildung_ein_geschaeftsjahr(): void
    {
        try {
            $this->ruecklagen->anlegen(Ruecklagenart::Zweck, 'Ohne Frist', 'irgendwas', '2027-01-01');
            $this->fail('Zweckrücklage ohne „Verwendung geplant bis“');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Zeitvorstellung', $e->getMessage());
        }
        $frei = $this->ruecklagen->anlegen(Ruecklagenart::Frei, 'Freie Rücklage', 'Sicherung der Arbeit', '2020-01-01');
        $this->expectException(\DomainException::class);
        $this->ruecklagen->bilden($frei, '2026-12-31', '100', $this->beschluss('2027-01-10'));
    }

    #[Test]
    public function eroeffnung_storno_und_bewegungen_sind_unveraenderlich(): void
    {
        $id = $this->ruecklagen->anlegen(Ruecklagenart::Wiederbeschaffung, 'Beamer', 'Ersatz des Beamers', '2026-12-31');
        $this->ruecklagen->eroeffnen($id, '2026-12-31', '800', null, 'Excel-Kassenbuch 2026, Blatt Rücklagen');
        $bewegung = (int) DB::table('ruecklage_bewegung')->where('ruecklage_id', $id)->value('id');

        $this->ruecklagen->stornieren($bewegung, 'Betrag war 850 €');
        $this->ruecklagen->eroeffnen($id, '2026-12-31', '850', null, 'Excel-Kassenbuch 2026, korrigiert');
        $this->assertSame('850.00', $this->ruecklagen->stand($id, '2027-01-01'));
        $this->assertSame(['eroeffnung', 'storno', 'eroeffnung'], array_column($this->ruecklagen->bewegungen($id), 'art'));
        $this->assertTrue($this->ruecklagen->bewegungen($id)[0]->storniert);

        try {
            $this->ruecklagen->stornieren($bewegung, 'noch einmal');
            $this->fail('doppeltes Storno');
        } catch (\DomainException) {
        }
        $this->expectException(QueryException::class);
        DB::table('ruecklage_bewegung')->where('id', $bewegung)->update(['betrag' => 1]);
    }

    #[Test]
    public function die_datenbank_verlangt_beschluss_bei_bildung(): void
    {
        $id = $this->ruecklagen->anlegen(Ruecklagenart::Frei, 'Freie Rücklage', 'Sicherung', '2027-01-01');
        $this->expectException(QueryException::class);
        DB::insert("insert into ruecklage_bewegung (ruecklage_id, art, stichtag, betrag) values (?, 'bildung', '2027-12-31', 10)", [$id]);
    }

    #[Test]
    public function hoechstbetrag_freie_ruecklage_mit_nachholung_und_warnung(): void
    {
        // 2027: Spenden 10.000 (ideell), Zinsen 300 (Vermögensverwaltung), Verlust im Verkauf (zählt als 0)
        $this->einnahme('2027-03-01', '10000.00', Sphaere::Ideell);
        $this->einnahme('2027-06-30', '300.00', Sphaere::Vermoegensverwaltung);
        $this->einnahme('2027-07-01', '-50.00', Sphaere::Wirtschaftlich);
        $frei = $this->ruecklagen->anlegen(Ruecklagenart::Frei, 'Freie Rücklage', 'Sicherung der Vereinsarbeit', '2027-01-01');

        $h = $this->ruecklagen->hoechstbetragFrei($this->jahr(2027));
        $this->assertSame([100.0, 1000.0, 1100.0, 0.0, 0.0, 1100.0],
            [$h['vermoegensverwaltung'], $h['sonstige'], $h['basis'], $h['nachholung'], $h['gebildet'], $h['moeglich']]);
        $this->assertStringContainsString('⅓ des Überschusses', Ruecklagen::rechnung($h));

        $this->ruecklagen->bilden($frei, '2027-12-31', '400', $this->beschluss('2028-01-15'));

        // 2028: Spenden 2.000 → 200; nachholbar sind die 700 aus 2027
        $this->einnahme('2028-03-01', '2000.00', Sphaere::Ideell);
        $h = $this->ruecklagen->hoechstbetragFrei($this->jahr(2028));
        $this->assertSame([200.0, 700.0, 900.0], [$h['basis'], $h['nachholung'], $h['moeglich']]);

        $warnungen = $this->ruecklagen->bilden($frei, '2028-12-31', '1000', $this->beschluss('2029-01-15'));
        $this->assertCount(1, array_filter($warnungen, fn (string $w): bool => str_contains($w, 'über dem Höchstbetrag')));
        $this->assertSame(-100.0, $this->ruecklagen->hoechstbetragFrei($this->jahr(2028))['moeglich']);
    }

    #[Test]
    public function warnt_bei_spaeter_bildung_und_wenn_mehr_gebunden_als_vorhanden(): void
    {
        $this->einnahme('2027-03-01', '500.00', Sphaere::Ideell);
        $id = $this->ruecklagen->anlegen(Ruecklagenart::Wiederbeschaffung, 'Zelt', 'Ersatz Festzelt', '2027-01-01');

        $warnungen = $this->ruecklagen->bilden($id, '2027-12-31', '800', $this->beschluss('2030-02-01'));
        $this->assertCount(2, $warnungen);
        $this->assertStringContainsString('§ 62 Abs. 2 AO', $warnungen[0]);
        $this->assertStringContainsString('höher als das Geldvermögen', $warnungen[1]);
    }

    #[Test]
    public function vorschlag_aus_projektausgaben_und_ueberfaellige_zweckruecklagen(): void
    {
        $this->einnahme('2027-03-01', '5000.00', Sphaere::Ideell);
        $projekt = app(Projekte::class)->anlegen('Schulgarten', Projektart::Anschaffung, '2027-01-01');
        $id = $this->ruecklagen->anlegen(Ruecklagenart::Zweck, 'Schulgarten', 'Hochbeete und Werkzeug', '2027-01-01', $projekt, verwendungBis: '2028-06-30');
        $this->assertNull($this->ruecklagen->vorschlagAufloesung($id, '2028-03-01'));

        $this->ruecklagen->bilden($id, '2027-12-31', '1500', $this->beschluss('2028-01-20'));
        $this->einnahme('2027-11-01', '-200.00', Sphaere::Ideell, $projekt);  // vor der Bildung: zählt nicht
        $this->einnahme('2028-03-01', '-600.00', Sphaere::Ideell, $projekt);
        $this->einnahme('2028-04-01', '-300.00', Sphaere::Ideell, $projekt);

        $this->assertSame('900.00', $this->ruecklagen->vorschlagAufloesung($id, '2028-04-30'));
        $this->ruecklagen->aufloesen($id, Bewegungsart::AufloesungVerwendung, '2028-04-30', '600', null);
        $this->assertSame('300.00', $this->ruecklagen->vorschlagAufloesung($id, '2028-04-30'));

        $this->assertSame([], $this->ruecklagen->ueberfaellig('2028-06-30'));
        $this->assertSame([$id], $this->ruecklagen->ueberfaellig('2028-07-01'));
    }

    #[Test]
    public function spiegel_und_mittel_je_geschaeftsjahr(): void
    {
        $this->einnahme('2027-03-01', '5000.00', Sphaere::Ideell);
        $id = $this->ruecklagen->anlegen(Ruecklagenart::Wiederbeschaffung, 'Beamer', 'Ersatz des Beamers', '2026-12-31');
        $this->ruecklagen->eroeffnen($id, '2026-12-31', '500', null, 'Altbestand');
        $this->ruecklagen->bilden($id, '2027-12-31', '700', $this->beschluss('2028-01-10'));
        $this->ruecklagen->aufloesen($id, Bewegungsart::AufloesungVerwendung, '2027-12-31', '200', null);

        $spiegel = $this->ruecklagen->spiegel('2027-01-01', '2027-12-31');
        $this->assertSame(['500.00', '700.00', '-200.00', '1000.00'],
            [$spiegel[0]->anfang, $spiegel[0]->bildung, $spiegel[0]->aufloesung, $spiegel[0]->ende]);
        $this->assertSame(['zufuehrung' => 700.0, 'aufloesung' => -200.0], $this->ruecklagen->jeGeschaeftsjahr()[$this->jahr(2027)]);
    }

    #[Test]
    public function bericht_mit_spiegel_vermoegen_und_mittelverwendung(): void
    {
        $this->einnahme('2027-03-01', '5000.00', Sphaere::Ideell);
        $this->einnahme('2027-04-01', '-1000.00', Sphaere::Ideell);
        $id = $this->ruecklagen->anlegen(Ruecklagenart::Zweck, 'Spielgeräte', 'Neue Spielgeräte', '2027-01-01', verwendungBis: '2029-12-31');
        $this->ruecklagen->bilden($id, '2027-12-31', '1500', $this->beschluss('2028-01-10'));

        $jahre = DB::select("select id, bezeichnung, lower(zeitraum)::text as beginn, (upper(zeitraum) - 1)::text as ende, upper(zeitraum)::text as bis
                               from geschaeftsjahr where zeitraum @> '2027-06-01'::date");
        $tabellen = array_column(array_map(fn (Tabelle $t): array => [$t->titel, $t], app(Steuerauswertung::class)->bericht(array_values($jahre))->tabellen), 1, 0);

        $spiegel = $tabellen['Rücklagenspiegel 2027'];
        $this->assertSame(['Spielgeräte', 'Zweckrücklage', 0.0, 1500.0, 0.0, 1500.0], array_slice($spiegel->zeilen[0], 0, 6));
        $this->assertSame(500.0, $spiegel->zeilen[2][5]);  // freie Rücklage noch möglich: 10 % von 5.000 €

        $vermoegen = array_column($tabellen['Vermögensübersicht zum 31.12.2027']->zeilen, 4, 0);
        $this->assertSame([1500.0, 2500.0], [$vermoegen['davon durch Rücklagen gebunden'], $vermoegen['davon frei verfügbar']]);

        $mv = array_column($tabellen['Mittelverwendungsrechnung 2027']->zeilen, 1, 0);
        $this->assertSame([5000.0, -1000.0, -1500.0, 2500.0], [$mv['Zufluss zeitnah zu verwendender Mittel'],
            $mv['Satzungsgemäße Verwendung (Ausgaben ideeller Bereich)'], $mv['Zuführung zu Rücklagen (§ 62 AO)'], $mv['Mittelvortrag ins Folgejahr']]);
        $this->assertStringContainsString('unter der Grenze', (string) $tabellen['Mittelverwendungsrechnung 2027']->hinweis);
    }

    #[Test]
    public function mittelverwendung_verbraucht_aelteste_mittel_zuerst_und_meldet_abgelaufene(): void
    {
        $jahre = [(object) ['id' => 1, 'bezeichnung' => '2027', 'ende' => '2027-12-31'], (object) ['id' => 2, 'bezeichnung' => '2028', 'ende' => '2028-12-31'],
            (object) ['id' => 3, 'bezeichnung' => '2029', 'ende' => '2029-12-31']];
        $summe = fn (int $jahr, string $sphaere, bool $einnahme, string $betrag): object => (object) ['geschaeftsjahr_id' => $jahr, 'sphaere' => $sphaere, 'einnahme' => $einnahme, 'betrag' => $betrag];
        $summen = [
            $summe(1, 'ideell', true, '1000'), $summe(1, 'ideell', false, '-200'),
            $summe(2, 'ideell', true, '500'), $summe(2, 'ideell', false, '-300'),
            $summe(3, 'ideell', true, '100'), $summe(3, 'ideell', false, '-100'),
        ];
        $w = Mittelverwendung::rechnen($jahre, $summen, [2 => ['zufuehrung' => 100.0, 'aufloesung' => 0.0]]);

        $this->assertSame(800.0, $w[1]['ende']);
        // 2028: 300 Verwendung + 100 Rücklage verbrauchen Mittel aus 2027; von 2027 bleiben 400, fällig bis Ende 2029
        $this->assertSame([900.0, 400.0], [$w[2]['ende'], $w[2]['faellig']]);
        // 2029: 100 verbraucht, aus 2027 bleiben 300: Frist abgelaufen
        $this->assertSame([900.0, 300.0, 500.0], [$w[3]['ende'], $w[3]['abgelaufen'], $w[3]['faellig']]);
    }

    private function beschluss(string $am): int
    {
        return app(Beschluesse::class)->erfassen($this->gremium, $am, 'sitzung', 'Rücklage', 'Der Vorstand beschließt die Rücklage.');
    }

    private function jahr(int $jahr): int
    {
        return (int) app(Geschaeftsjahre::class)->zumDatum("{$jahr}-06-01")?->id;
    }

    /** Ein Kontoumsatz mit einer Buchungszeile; negativ = Ausgabe */
    private function einnahme(string $tag, string $betrag, Sphaere $sphaere, ?int $projekt = null): void
    {
        $richtung = (float) $betrag > 0 ? Richtung::Einnahme : Richtung::Ausgabe;
        $name = 'Test '.$sphaere->value.' '.$richtung->value;
        $kategorie = $this->kategorien[$name] ??= app(Buchungskategorien::class)->mitSphaere('2027-01-01', $name, $richtung, $sphaere);
        app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, $tag, 'Testbuchung', [
            app(Kontoumsaetze::class)->erfassen($this->giro, $tag, $betrag, ['verwendungszweck' => 'TEST '.$tag]),
        ], [new Buchungszeile($betrag, $kategorie, $sphaere, projekt: $projekt)]);
    }
}

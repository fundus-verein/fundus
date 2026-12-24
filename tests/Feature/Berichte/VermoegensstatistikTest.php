<?php

declare(strict_types=1);

namespace Tests\Feature\Berichte;

use App\Berichte\Bericht;
use App\Berichte\Berichtsausgabe;
use App\Berichte\Bindungen;
use App\Berichte\Sankey;
use App\Berichte\Vermoegensauswahl;
use App\Berichte\Vermoegensstatistik;
use App\Berichte\Wasserfall;
use App\Filament\Querverweise;
use App\Filament\Seiten\Berichte\Vermoegensseite;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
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
use App\Ruecklagen\Ruecklagen;
use App\Ruecklagen\Ruecklagenart;
use App\Spenden\Spenden;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Berichte › Vermögen (Fachkonzept 16, 24.11.2026, 6.12.2026): Mittelfluss als Sankey, Wasserfall vom Anfangs- zum Endbestand, Monatsenden, Prüfpfad */
final class VermoegensstatistikTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $giro;

    private int $fest;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Kasse, Rolle::Vorsitz);

        $jahre = app(Geschaeftsjahre::class);
        $jahre->anlegen(2025);
        $jahre->anlegen(2026);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2025-01-01', 'Testgiro');
        $kategorien = app(Buchungskategorien::class);
        $beitrag = $kategorien->mitSphaere('2025-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
        $gebuehr = $kategorien->mitSphaere('2025-01-01', 'Testgebühr', Richtung::Ausgabe, Sphaere::Vermoegensverwaltung);
        $verkauf = $kategorien->mitSphaere('2025-01-01', 'Kuchenverkauf', Richtung::Einnahme, Sphaere::Wirtschaftlich);
        $this->fest = app(Projekte::class)->anlegen('Sommerfest 2026', Projektart::Veranstaltung, '2026-01-01');

        $umsaetze = app(Kontoumsaetze::class);
        $buchungen = app(Buchungen::class);
        $buchen = function (string $tag, string $betrag, int $kategorie, Sphaere $sphaere, ?int $projekt = null) use ($umsaetze, $buchungen): int {
            $umsatz = $umsaetze->erfassen($this->giro, $tag, $betrag);

            return $buchungen->erfassen(Buchungsart::EinnahmeAusgabe, $tag, 'Test', [$umsatz],
                [new Buchungszeile($betrag, $kategorie, $sphaere, projekt: $projekt)]);
        };
        $buchen('2025-03-01', '50.00', $beitrag, Sphaere::Ideell);
        $buchen('2026-03-01', '120.00', $beitrag, Sphaere::Ideell);
        $buchen('2026-03-02', '-7.50', $gebuehr, Sphaere::Vermoegensverwaltung);
        $buchen('2026-06-20', '300.00', $verkauf, Sphaere::Wirtschaftlich, $this->fest);
        // Ein ungebuchter Umsatz: bewegt den Bestand, aber keine Sphäre
        $umsaetze->erfassen($this->giro, '2026-07-01', '-20.00');
    }

    /** Das Sankey eines Berichts (erstes Diagramm) */
    private function sankey(Bericht $bericht): Sankey
    {
        $sankey = $bericht->diagramme[0] ?? null;
        $this->assertInstanceOf(Sankey::class, $sankey);

        return $sankey;
    }

    /** Der Wasserfall eines Berichts (zweites Diagramm, nur mit Bestand) */
    private function wasserfall(Bericht $bericht): Wasserfall
    {
        $wasserfall = $bericht->diagramme[1] ?? null;
        $this->assertInstanceOf(Wasserfall::class, $wasserfall);

        return $wasserfall;
    }

    /** @return array<string, float> Betrag je Stufe des Wasserfalls, Schlüssel = Beschriftung in einer Zeile */
    private function stufen(Bericht $bericht): array
    {
        $stufen = [];
        foreach ($this->wasserfall($bericht)->stufen() as $s) {
            $stufen[str_replace("\n", ' ', $s['text'])] = $s['betrag'];
        }

        return $stufen;
    }

    /** @return array<string, float> Wert je Knoten des Sankey */
    private function knoten(Bericht $bericht): array
    {
        $sankey = $this->sankey($bericht);
        $werte = [];
        foreach ($sankey->fluesse() as $f) {
            $werte[$f['von']] = $sankey->wert($f['von']);
            $werte[$f['nach']] = $sankey->wert($f['nach']);
        }

        return $werte;
    }

    #[Test]
    public function der_wasserfall_geht_vom_anfangs_zum_endbestand_auf(): void
    {
        $bericht = app(Vermoegensstatistik::class)->bericht(new Vermoegensauswahl('2026-01-01', '2026-12-31', sonstigeAb: 0.0));
        $stufen = $this->stufen($bericht);

        $this->assertSame(50.0, $stufen['Anfangsbestand 01.01.2026']);
        $this->assertSame(120.0, $stufen['Einnahmen Ideeller Bereich']);
        $this->assertSame(-7.5, $stufen['Ausgaben Vermögensverwaltung']);
        $this->assertSame(-20.0, $stufen['Übrige Abgänge nicht gebucht, Transfers'], 'der ungebuchte Umsatz steht als übriger Abgang da');
        $this->assertSame(442.5, $stufen['Endbestand 31.12.2026'], '50 + 120 − 7,50 + 300 − 20 (ungebucht)');
        $this->assertArrayNotHasKey('Einnahmen Zweckbetrieb', $stufen, 'Sphären ohne Bewegung haben keine Säule');
        $this->assertEqualsWithDelta(442.5, array_sum(array_slice($stufen, 0, -1)), 0.001, 'die Säulen enden genau beim Endbestand');

        // Sphären-Tabelle wie „Steuer und Finanzen“
        $this->assertSame(['Gesamt', 420.0, -7.5, 412.5], $bericht->tabellen[0]->zeilen[4]);
    }

    #[Test]
    public function das_vermoegen_laeuft_gestaucht_unter_dem_mittelfluss(): void
    {
        $bericht = app(Vermoegensstatistik::class)->bericht(new Vermoegensauswahl('2026-01-01', '2026-12-31', sonstigeAb: 0.0));
        $werte = $this->knoten($bericht);

        // 11.12.2026: Bestand links und rechts als Knoten, dazwischen der unveränderte Teil gestaucht
        $this->assertSame(50.0, $werte['anfang:frei']);
        $this->assertSame(442.5, $werte['ende:frei'], 'der Endbestand stimmt mit dem Kontostand überein');
        $this->assertSame(7.5, $werte['s:vermoegensverwaltung'], 'der Fehlbetrag kommt aus dem Vermögen');
        $this->assertSame(20.0, $werte['uebrig:ab'], 'der ungebuchte Umsatz fließt als übriger Abgang ab');
        $durchlauf = collect($this->sankey($bericht)->fluesse())->first(fn (array $f): bool => $f['von'] === 'anfang:frei' && $f['nach'] === 'ende:frei');
        $this->assertNotNull($durchlauf);
        $this->assertSame(22.5, $durchlauf['betrag'], '50 − 7,50 Fehlbetrag − 20 übrige Abgänge');
        $this->assertSame(1.0, $durchlauf['gestaucht']);
        $this->assertArrayNotHasKey('fehl', $werte);
        $this->assertArrayNotHasKey('anfang:ruecklagen', $werte, 'ohne Rücklagen keine Rücklagen-Schicht');
    }

    #[Test]
    public function das_svg_beschriftet_jeden_knoten_und_jede_saeule(): void
    {
        $bericht = app(Vermoegensstatistik::class)->bericht(new Vermoegensauswahl('2026-01-01', '2026-12-31', sonstigeAb: 0.0));
        $sankey = $this->sankey($bericht)->svg();
        $wasserfall = $this->wasserfall($bericht)->svg();

        foreach (['Testbeitrag', 'Kuchenverkauf', 'Testgebühr', 'Frei verfügbar 31.12.2025', 'Frei verfügbar 31.12.2026', 'Übrige Abgänge', '442,50 €', 'Frei verfügbar: 50,00 € am 31.12.2025'] as $text) {
            $this->assertStringContainsString($text, $sankey);
        }
        foreach (['Anfangsbestand', '+120,00 €', '−7,50 €', '−20,00 €', '442,50 €'] as $text) {
            $this->assertStringContainsString($text, $wasserfall);
        }
        $this->assertNotFalse(simplexml_load_string($sankey), 'gültiges SVG');

        // Ein großer Bestand wird gestaucht und trägt das Bruchzeichen; der Strom bestimmt den Maßstab nicht
        $gross = (new Sankey('Test', 3))->knoten('a', 'Anfang', 0, '#1baf7a')->knoten('e', 'Einnahme', 0, '#2a78d6')
            ->knoten('s', 'Sphäre', 1, '#2a78d6')->knoten('z', 'Ende', 2, '#1baf7a')
            ->fluss('e', 's', 100.0)->fluss('s', 'z', 100.0)->fluss('a', 'z', 100000.0, gestaucht: 1.0);
        $this->assertStringContainsString('sankey-bruch', $gross->svg());
        $this->assertStringContainsString('100.000,00 €', $gross->svg(), 'beschriftet mit dem echten Betrag');
        $this->assertNotFalse(simplexml_load_string($wasserfall), 'gültiges SVG');
    }

    #[Test]
    public function ohne_anfangsbestand_endet_der_wasserfall_beim_ergebnis(): void
    {
        // 2025: kein Anfangsbestand; 50 € Beitrag, 10 € Gebühr
        $kategorie = (int) DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Testgebühr')->value('buchungskategorie_id');
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, '2025-04-01', '-10.00');
        app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2025-04-01', 'Test', [$umsatz],
            [new Buchungszeile('-10.00', $kategorie, Sphaere::Vermoegensverwaltung)]);

        $bericht = app(Vermoegensstatistik::class)->bericht(new Vermoegensauswahl('2025-01-01', '2025-12-31'));
        $stufen = $this->stufen($bericht);

        $this->assertSame(0.0, $stufen['Anfangsbestand 01.01.2025']);
        $this->assertSame(40.0, $stufen['Endbestand 31.12.2025']);
        $this->assertSame(10.0, $this->knoten($bericht)['fehl']);
    }

    #[Test]
    public function ein_negativer_endbestand_steht_mit_minus_und_ohne_aufteilung_da(): void
    {
        $wasserfall = (new Wasserfall('Test'))
            ->summe("Anfangsbestand\n01.01.2026", 100.0)
            ->veraenderung("Übrige Abgänge\nnicht gebucht", -150.0, '#8a8a85')
            ->summe("Endbestand\n31.12.2026", -50.0, [['gebunden', 0.0, '#6250d6'], ['frei', 0.0, '#1baf7a']]);

        $this->assertSame([], $wasserfall->stufen()[2]['teile']);
        $svg = $wasserfall->svg();
        $this->assertStringContainsString('−50,00 €', $svg);
        $this->assertStringNotContainsString('gebunden', $svg, 'keine Legende ohne Aufteilung');
    }

    #[Test]
    public function mit_projektfilter_gibt_es_keinen_bestand_und_die_projekte_als_posten(): void
    {
        $bericht = app(Vermoegensstatistik::class)->bericht(new Vermoegensauswahl('2026-01-01', '2026-12-31',
            projekte: [$this->fest], gliederung: Vermoegensauswahl::NACH_PROJEKT));
        $werte = $this->knoten($bericht);

        $this->assertArrayNotHasKey('anfang', $werte);
        $this->assertSame(300.0, $werte['ueber']);
        $this->assertCount(2, $bericht->diagramme, 'ohne Bestand kein Wasserfall: Sankey und Monatssäulen');
        $this->assertSame([['Sommerfest 2026', 300.0, 100.0], ['Gesamt', 300.0, 100.0]], $bericht->tabellen[1]->zeilen);
    }

    #[Test]
    public function kleine_posten_stehen_unter_sonstige(): void
    {
        $bericht = app(Vermoegensstatistik::class)->bericht(new Vermoegensauswahl('2026-01-01', '2026-12-31', sonstigeAb: 30.0));

        $this->assertSame(['Kuchenverkauf', 'Sonstige Einnahmen', 'Gesamt'], array_column($bericht->tabellen[1]->zeilen, 0));
    }

    #[Test]
    public function ein_band_verweist_auf_genau_die_buchungen_dahinter(): void
    {
        $bericht = app(Vermoegensstatistik::class)->bericht(new Vermoegensauswahl('2026-01-01', '2026-12-31'));
        $fluss = collect($this->sankey($bericht)->fluesse())->first(fn (array $f): bool => $f['nach'] === 's:ideell');
        $this->assertNotNull($fluss);
        $this->assertNotNull($fluss['verweis']);
        $url = Querverweise::ausBericht($fluss['verweis']);
        $this->assertNotNull($url);
        $this->assertStringContainsString('von%5D=2026-01-01', $url);

        // Dieselbe Summe steht über der gefilterten Buchungsliste
        Livewire::test(Buchungsliste::class, ['tableFilters' => ['zeilen' => [
            'sphaeren' => ['ideell'], 'seite' => 'einnahme', 'von' => '2026-01-01', 'bis' => '2026-12-31',
        ]]])->assertSee('120,00 €')->assertSee('im gewählten Zeitraum');
    }

    #[Test]
    public function die_seite_zeigt_diagramme_und_das_pdf_enthaelt_sie(): void
    {
        Livewire::test(Vermoegensseite::class, ['von' => '2026-01-01', 'bis' => '2026-12-31'])
            ->assertOk()->assertSee('Mittelfluss 01.01.2026 – 31.12.2026')->assertSee('<svg', false)
            ->assertSee('Vom Anfangs- zum Endbestand')->assertSee('Geldvermögen je Monatsende');

        $bericht = app(Vermoegensstatistik::class)->bericht(new Vermoegensauswahl('2026-01-01', '2026-12-31'));
        $pdf = app(Berichtsausgabe::class)->pdf($bericht, '2026-11-24');
        $this->assertStringStartsWith('%PDF', $pdf);
    }

    #[Test]
    public function kassenpruefer_sehen_nur_zeitraeume_in_ihrem_pruefungszeitraum(): void
    {
        $pruefer = $this->mitZweitemFaktor($this->konto('Prüferin'));
        $this->aktiveRolle($pruefer, Rolle::Kassenpruefung, bezug: '[2025-01-01,2026-01-01)');
        $this->actingAs($pruefer);

        Livewire::test(Vermoegensseite::class, ['von' => '2026-01-01', 'bis' => '2026-12-31'])->assertOk()->assertSee('keine Zahlen');
        Livewire::test(Vermoegensseite::class, ['von' => '2025-01-01', 'bis' => '2025-12-31'])->assertOk()->assertSee('Mittelfluss 01.01.2025');
    }

    /** Projektspende 200 €, davon 50 € ausgegeben, und eine Zweckrücklage über 100 € zum 31.12.2026 */
    private function bindungenAnlegen(): void
    {
        $garten = app(Projekte::class)->anlegen('Schulgarten', Projektart::Spendenaktion, '2026-01-01');
        $spende = app(Buchungskategorien::class)->mitSphaere('2025-01-01', 'Testspende', Richtung::Einnahme, Sphaere::Ideell);
        $material = app(Buchungskategorien::class)->mitSphaere('2025-01-01', 'Testmaterial', Richtung::Ausgabe, Sphaere::Ideell);
        $umsaetze = app(Kontoumsaetze::class);
        $buchung = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2026-04-01', 'Spende Schulgarten',
            [$umsaetze->erfassen($this->giro, '2026-04-01', '200.00')], [new Buchungszeile('200.00', $spende, Sphaere::Ideell, projekt: $garten)]);
        $zeile = (int) DB::table('buchung_zeile')->where('buchung_id', $buchung)->value('id');
        app(Spenden::class)->ausBuchung($zeile, null, $garten);
        app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2026-05-01', 'Saatgut',
            [$umsaetze->erfassen($this->giro, '2026-05-01', '-50.00')], [new Buchungszeile('-50.00', $material, Sphaere::Ideell, projekt: $garten)]);

        $gremium = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Testvorstand', 'TV');
        $beschluss = app(Beschluesse::class)->erfassen($gremium, '2026-12-01', 'sitzung', 'Rücklage', 'Der Vorstand beschließt die Rücklage.');
        $ruecklage = app(Ruecklagen::class)->anlegen(Ruecklagenart::Zweck, 'Pausenhof', 'Spielgeräte', '2026-12-31', verwendungBis: '2028-06-30');
        app(Ruecklagen::class)->bilden($ruecklage, '2026-12-31', '100', $beschluss);
    }

    #[Test]
    public function frei_verfuegbar_ohne_ruecklagen_und_offene_zweckgebundene_spenden(): void
    {
        $this->bindungenAnlegen();
        $bericht = app(Vermoegensstatistik::class)->bericht(new Vermoegensauswahl('2026-01-01', '2026-12-31', sonstigeAb: 0.0));

        // Geldvermögen 592,50 € = 442,50 + 200 − 50; gebunden 100 (Rücklage) + 150 (Spende 200 − Ausgaben 50); frei 342,50
        $konten = array_column($bericht->tabellen[3]->zeilen, 4, 0);
        $this->assertSame(592.5, $konten['Geldvermögen']);
        $this->assertSame(100.0, $konten['davon durch Rücklagen gebunden']);
        $this->assertSame(150.0, $konten['davon zweckgebundene Spenden, noch nicht verwendet']);
        $this->assertSame(342.5, $konten['davon frei verfügbar']);

        // Sankey: Überschuss 570 € (270 ideell + 300 wirtschaftlich) geht mit 100 € in die Rücklagen-, mit 150 € in die
        // Spenden- und mit 320 € in die freie Schicht des Vermögensstroms
        $werte = $this->knoten($bericht);
        $this->assertSame(100.0, $werte['ende:ruecklagen']);
        $this->assertSame(150.0, $werte['ende:spenden']);
        $this->assertSame(342.5, $werte['ende:frei'], '22,50 Durchlauf + 320 Überschuss');
        $this->assertSame(50.0, $werte['anfang:frei']);
        $this->assertArrayNotHasKey('anfang:ruecklagen', $werte, 'am Vortag gab es weder Rücklagen noch Projektspenden');
        $this->assertSame(['Frei verfügbar: 50,00 € am 31.12.2025 → 342,50 € am 31.12.2026 (+292,50 €)',
            'Gebunden am 31.12.2026: Rücklagen 100,00 €, zweckgebundene Spenden 150,00 €'], $this->sankey($bericht)->kopf());

        // Wasserfall und Monatssäulen teilen den Endbestand in drei
        $stufen = $this->wasserfall($bericht)->stufen();
        $ende = end($stufen);
        $this->assertNotFalse($ende);
        $this->assertSame([100.0, 150.0, 342.5], array_column($ende['teile'], 1));
        $monat = $bericht->tabellen[4]->zeilen[11];
        $this->assertSame(['31.12.2026', 592.5, 100.0, 150.0, 342.5], $monat);
        $this->assertNotFalse(simplexml_load_string($this->sankey($bericht)->svg()), 'gültiges SVG mit Kopfzeilen');
    }

    #[Test]
    public function mehr_gebunden_als_ueberschuss_steht_als_umschichtung_da(): void
    {
        $aufteilung = Vermoegensstatistik::aufteilung(['ruecklagen' => 0.0, 'spenden' => 300.0, 'frei' => 0.0],
            ['ruecklagen' => 500.0, 'spenden' => 100.0, 'frei' => 0.0], 400.0, 50.0);

        $this->assertSame(['ruecklagen' => 400.0, 'spenden' => 0.0], $aufteilung['ueber'], 'nur so viel, wie der Überschuss hergibt');
        $this->assertSame(['ruecklagen' => 0.0, 'spenden' => 50.0], $aufteilung['fehl'], 'verwendete Spenden decken den Fehlbetrag');
        $this->assertSame(100.0, $aufteilung['gebunden'], '100 € kamen aus freiem Vermögen früherer Jahre in die Rücklage');
        $this->assertSame(150.0, $aufteilung['freigegeben']);
    }

    #[Test]
    public function ruecklage_aus_freiem_vermoegen_frueherer_jahre_ist_eine_umschichtung_im_strom(): void
    {
        $anfang = ['ruecklagen' => 0.0, 'spenden' => 0.0, 'frei' => 1000.0];
        $ende = ['ruecklagen' => 500.0, 'spenden' => 0.0, 'frei' => 800.0];
        $strom = Vermoegensstatistik::strom($anfang, $ende, Vermoegensstatistik::aufteilung($anfang, $ende, 300.0, 0.0), 300.0, 0.0, true);

        $this->assertNotNull($strom);
        $this->assertSame([['frei', 'ruecklagen', 200.0]], $strom['umschichtung'], '300 aus dem Überschuss, 200 aus freiem Vermögen');
        $this->assertSame(800.0, $strom['schichten']['frei']['durchlauf']);
        $this->assertSame(0.0, $strom['uebrige']);

        // Negativer Bestand: kein Strom, das Sankey zeigt Fehlbetrag und Überschuss wie bisher
        $this->assertNull(Vermoegensstatistik::strom(['ruecklagen' => 500.0, 'spenden' => 0.0, 'frei' => -200.0], $ende,
            Vermoegensstatistik::aufteilung($anfang, $ende, 300.0, 0.0), 300.0, 0.0, true));
    }

    #[Test]
    public function eine_ruecklage_fuer_das_projekt_bindet_die_spende_nicht_doppelt(): void
    {
        $this->bindungenAnlegen();
        $garten = (int) DB::table('projekt_zustand')->where('bezeichnung', 'Schulgarten')->value('projekt_id');
        $gremium = (int) DB::table('gremium')->orderByDesc('id')->value('id');
        $beschluss = app(Beschluesse::class)->erfassen($gremium, '2026-12-01', 'sitzung', 'Rücklage Garten', 'Rücklage für den Schulgarten.');
        $id = app(Ruecklagen::class)->anlegen(Ruecklagenart::Zweck, 'Schulgarten', 'Hochbeete', '2026-12-31', $garten, verwendungBis: '2027-06-30');
        app(Ruecklagen::class)->bilden($id, '2026-12-31', '120', $beschluss);

        $this->assertSame([$garten => 30.0], app(Bindungen::class)->spendenJeProjekt('2026-12-31'), '150 offen − 120 in der Rücklage');
    }
}

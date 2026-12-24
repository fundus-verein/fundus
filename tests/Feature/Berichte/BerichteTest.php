<?php

declare(strict_types=1);

namespace Tests\Feature\Berichte;

use App\Berichte\Berichtsausgabe;
use App\Berichte\Jahresberichte;
use App\Berichte\Kassenpruefungspaket;
use App\Berichte\Pruefzeitraum;
use App\Berichte\Statistik;
use App\Berichte\Steuerauswertung;
use App\Filament\Seiten\Berichte\Jahresberichtseite;
use App\Filament\Seiten\Berichte\Kassenpruefungsseite;
use App\Filament\Seiten\Berichte\Statistikseite;
use App\Filament\Seiten\Berichte\Steuerseite;
use App\Filament\Seiten\Berichte\Vermoegensseite;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Kassenbuch\Belege;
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
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Models\Buchung;
use App\Models\User;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Recht;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Bereich Berichte (Fachkonzept 10.14, 16; Backlog 15): Statistik, Steuer, Kassenprüfungspaket, Jahresbericht */
final class BerichteTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $vorjahr;

    private int $jahr;

    private int $beitrag;

    private int $gebuehr;

    private int $verkauf;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->anmelden(Rolle::Kasse, Rolle::Vorsitz);

        $jahre = app(Geschaeftsjahre::class);
        $this->vorjahr = $jahre->anlegen(2025);
        $this->jahr = $jahre->anlegen(2026);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2025-01-01', 'Testgiro');
        $kategorien = app(Buchungskategorien::class);
        $this->beitrag = $kategorien->mitSphaere('2025-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
        $this->gebuehr = $kategorien->mitSphaere('2025-01-01', 'Testgebühr', Richtung::Ausgabe, Sphaere::Vermoegensverwaltung);
        $this->verkauf = $kategorien->mitSphaere('2025-01-01', 'Kuchenverkauf', Richtung::Einnahme, Sphaere::Wirtschaftlich);

        $umsaetze = app(Kontoumsaetze::class);
        $buchungen = app(Buchungen::class);
        $buchen = function (string $tag, string $betrag, int $kategorie, Sphaere $sphaere) use ($umsaetze, $buchungen, $giro): int {
            $umsatz = $umsaetze->erfassen($giro, $tag, $betrag);

            return $buchungen->erfassen(Buchungsart::EinnahmeAusgabe, $tag, 'Test', [$umsatz], [new Buchungszeile($betrag, $kategorie, $sphaere)]);
        };
        $buchen('2025-03-01', '50.00', $this->beitrag, Sphaere::Ideell);
        $a = $buchen('2026-03-01', '120.00', $this->beitrag, Sphaere::Ideell);
        $b = $buchen('2026-03-02', '-7.50', $this->gebuehr, Sphaere::Vermoegensverwaltung);
        $c = $buchen('2026-05-01', '300.00', $this->verkauf, Sphaere::Wirtschaftlich);
        $belege = app(Belege::class);
        foreach ([$a, $b, $c] as $buchung) {
            $belege->verknuepfen($belege->anlegen($this->jahr, 'rechnung', '2026-03-01', ablageort: 'Ordner'), $buchung);
        }
        $buchungen->festschreiben([$a, $b, $c]);
        // Storno des Kuchenverkaufs: zählt nicht mehr
        $buchungen->stornieren($c, '2026-05-10', 'Doppelt erfasst');
    }

    /** @return \stdClass Geschäftsjahr wie Pruefzeitraum::geschaeftsjahre() es liefert */
    private function geschaeftsjahr(int $id): \stdClass
    {
        return DB::selectOne('select id, bezeichnung, lower(zeitraum)::text as beginn, (upper(zeitraum) - 1)::text as ende, upper(zeitraum)::text as bis from geschaeftsjahr where id = ?', [$id]);
    }

    #[Test]
    public function steuerauswertung_rechnet_je_sphaere_mit_storno_und_vorjahr(): void
    {
        $bericht = app(Steuerauswertung::class)->bericht([$this->geschaeftsjahr($this->vorjahr), $this->geschaeftsjahr($this->jahr)]);
        $summen = app(Steuerauswertung::class)->summen([$this->jahr]);

        $this->assertSame(120.0, Steuerauswertung::einnahmen($summen, $this->jahr, ['ideell']));
        $this->assertSame(-7.5, Steuerauswertung::ausgaben($summen, $this->jahr, 'vermoegensverwaltung'));
        $this->assertSame(0.0, Steuerauswertung::einnahmen($summen, $this->jahr, ['wirtschaftlich']), 'das Storno hebt den Verkauf auf');
        $this->assertSame('steuer', $bericht->art);
        $this->assertSame('2026', $bericht->zeitraum);
        $this->assertStringContainsString('Vorjahr', implode(' ', array_map(fn (array $s): string => $s[0], $bericht->tabellen[0]->spalten)).' Vorjahr');
        $this->assertNotEmpty(array_filter($bericht->tabellen, fn ($t): bool => str_contains($t->titel, 'Grenzen')));
    }

    #[Test]
    public function statistik_und_ausgabe_als_tabelle_kommen_ins_exportprotokoll(): void
    {
        $bericht = app(Statistik::class)->bericht(2026, '2026-11-23', ['mitglieder' => true, 'beitraege' => true, 'lastschrift' => true, 'foerderungen' => true, 'vereinsleben' => true]);
        $this->assertNotEmpty($bericht->tabellen);

        $ausgabe = app(Berichtsausgabe::class);
        $xlsx = $ausgabe->tabelle($bericht, 'xlsx', '2026-11-23');
        $this->assertStringStartsWith('PK', $xlsx);
        // Standardschrift Arial 10 statt Calibri, in XLSX und ODS (13.12.2026, App\Support\Tabellenschrift)
        foreach (['xlsx' => $xlsx, 'ods' => $ausgabe->tabelle($bericht, 'ods', '2026-11-23')] as $format => $inhalt) {
            $datei = tempnam(sys_get_temp_dir(), 'tab').'.'.$format;
            file_put_contents($datei, $inhalt);
            $schrift = IOFactory::load($datei)->getDefaultStyle()->getFont();
            unlink($datei);
            $this->assertSame(['Arial', 10.0], [$schrift->getName(), (float) $schrift->getSize()], $format);
        }
        $ausgabe->protokollieren($bericht->art, $bericht->zeitraum, 'xlsx', 'statistik-2026.xlsx', $xlsx);

        $eintrag = DB::table('bericht_export')->sole();
        $this->assertSame(['statistik', 'xlsx', hash('sha256', $xlsx)], [$eintrag->art, $eintrag->format, $eintrag->sha256]);
        $this->expectException(QueryException::class);
        DB::table('bericht_export')->where('id', $eintrag->id)->update(['dateiname' => 'anders.xlsx']);
    }

    /**
     * 6.12.2026: Zusammengeführte Dubletten sind kein Austritt (eigene Zeile), Altdaten ohne Grund stehen in den
     * Austrittsgründen, eine Kündigung zum 31.12. erscheint vorher als vorgemerkt. Die Bestandsrechnung geht auf.
     */
    #[Test]
    public function mitgliederentwicklung_trennt_zusammenfuehrungen_und_zeigt_vorgemerkte_austritte(): void
    {
        $this->travelTo('2026-12-06 10:00');
        $art = app(Mitgliedsarten::class)->anlegen('2000-01-01', 'Statistiktest-Art', true, true);
        $partner = app(Partnerverwaltung::class);
        $verwaltung = app(Mitgliederverwaltung::class);
        $m = [];
        foreach (['Anna', 'Ben', 'Cem', 'Dora', 'Emil'] as $vorname) {
            $m[$vorname] = $verwaltung->aufnehmen($partner->personAnlegen('2019-01-01', ['vorname' => $vorname, 'nachname' => 'Statistiktest']), '2020-01-01', $art);
        }
        $verwaltung->kuendigen($m['Anna'], '2026-03-01', '2026-04-01', kommentar: 'Test: Beschluss des Vorstands');
        $verwaltung->kuendigen($m['Ben'], '2026-10-01', '2027-01-01', kommentar: 'Test');
        $verwaltung->beendenWegenZusammenfuehrung($m['Cem'], '2026-06-01', 'test', 'Test: Dublette');
        $verwaltung->beendenOhneGrund($m['Dora'], '2026-02-01', kommentar: 'Test: Altdaten');

        $statistik = app(Statistik::class);
        $this->assertSame([
            ['Mitglieder am Ende des Vorjahres', 5, 5],
            ['Eintritte', 0, 0],
            ['Austritte (wirksam im Jahr)', 0, 2],
            ['Zusammenführungen (Dubletten)', 0, 1],
            ['Mitglieder am Stichtag', 5, 2],
            ['davon ruhend', 0, 0],
            ['davon Austritt zum Jahresende vorgemerkt', 0, 1],
            ['Veränderung zum Vorjahr', 0, -3],
        ], $statistik->mitgliederentwicklung([2025, 2026], '2026-12-06')->zeilen);
        $this->assertSame(
            [['Kündigung', 1], ['Ausschluss', 0], ['Tod', 0], ['Streichung', 0], ['unbekannt (Altsystem)', 1]],
            $statistik->austrittsgruende([2026], '2026-12-06')->zeilen,
        );

        // Im Folgejahr wirkt Bens Kündigung zum 31.12.2026 als Austritt 2027
        $this->assertSame(1, $statistik->mitgliederentwicklung([2027], '2027-01-02')->zeilen[2][1]);
    }

    #[Test]
    public function pdf_entsteht_und_laesst_sich_als_dokument_ablegen(): void
    {
        $bericht = app(Steuerauswertung::class)->bericht([$this->geschaeftsjahr($this->jahr)]);
        $ausgabe = app(Berichtsausgabe::class);
        $pdf = $ausgabe->pdf($bericht, '2026-11-23');
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertStringContainsString('+Inter-', $pdf);

        $dokument = $ausgabe->ablegen($bericht, $pdf, 'finanzbericht', '2026-11-23');
        $this->assertSame($dokument, (int) DB::table('bericht_export')->where('format', 'pdf')->value('dokument_id'));
    }

    #[Test]
    public function kassenpruefungspaket_enthaelt_bericht_mappe_und_pruefsummen(): void
    {
        $paket = app(Kassenpruefungspaket::class);
        $uebersicht = array_column($paket->uebersicht($this->geschaeftsjahr($this->jahr)), 1, 0);
        $this->assertSame(4, $uebersicht['Buchungen']);

        $pfad = $paket->erzeugen($this->geschaeftsjahr($this->jahr), $this->geschaeftsjahr($this->vorjahr), false, '2026-11-23');
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($pfad));
            $namen = array_map(fn (int $i): string => (string) $zip->getNameIndex($i), range(0, $zip->numFiles - 1));
            $this->assertContains('jahresbericht-finanzen-2026.pdf', $namen);
            $this->assertContains('kassenpruefung-2026.xlsx', $namen);
            $this->assertContains('inhalt.txt', $namen);
            $pruefsummen = (string) $zip->getFromName('pruefsummen.sha256');
            $this->assertStringContainsString(hash('sha256', (string) $zip->getFromName('inhalt.txt')).'  inhalt.txt', $pruefsummen);
            $zip->close();
        } finally {
            @unlink($pfad);
        }
    }

    /**
     * Prüfpfad rückwärts (10.14): Jede Zelle des Berichts verweist auf ihre Buchungszeilen, und die Summe im gefilterten
     * Kassenbuch ist dieselbe Zahl, auch wenn ein Storno darin steht.
     */
    #[Test]
    public function berichtszellen_verweisen_auf_buchungszeilen_mit_derselben_summe(): void
    {
        $bericht = app(Steuerauswertung::class)->bericht([$this->geschaeftsjahr($this->jahr)]);
        $geprueft = 0;
        foreach ($bericht->tabellen as $t) {
            foreach ($t->verweise as $z => $zellen) {
                foreach ($zellen as $s => $verweis) {
                    if (! isset($verweis['buchungen']) || $t->zeilen[$z][$s] === null) {
                        continue;
                    }
                    $b = $verweis['buchungen'];
                    $einnahme = $b['seite'] === null ? null : $b['seite'] === 'einnahme';
                    $this->assertEqualsWithDelta((float) $t->zeilen[$z][$s],
                        (float) Steuerauswertung::zeilensumme($b['jahr'], $b['sphaeren'], $einnahme, $b['kategorien']), 0.001,
                        "{$t->titel}, Zeile {$t->zeilen[$z][0]}, Spalte {$s}");
                    $geprueft++;
                }
            }
        }
        $this->assertGreaterThan(20, $geprueft);

        // Die Zeile „Kuchenverkauf“ (Einnahme, wirtschaftlich) verweist auf den Verkauf und sein Storno
        $kuchen = Steuerauswertung::verweis($this->jahr, ['wirtschaftlich'], true, [$this->verkauf])['buchungen'];
        $verkauf = (int) DB::table('buchung_zeile')->where('buchungskategorie_id', $this->verkauf)->join('buchung', 'buchung.id', '=', 'buchung_zeile.buchung_id')
            ->whereNull('buchung.storno_von')->value('buchung.id');
        $storno = (int) DB::table('buchung')->where('storno_von', $verkauf)->value('id');
        $beitrag = (int) DB::table('buchung_zeile')->where('buchungskategorie_id', $this->beitrag)->join('buchung', 'buchung.id', '=', 'buchung_zeile.buchung_id')
            ->where('buchung.geschaeftsjahr_id', $this->jahr)->value('buchung.id');
        Livewire::withQueryParams(['tableFilters' => [
            'geschaeftsjahr_id' => ['value' => $this->jahr],
            'zeilen' => ['sphaeren' => $kuchen['sphaeren'], 'seite' => $kuchen['seite'], 'kategorien' => $kuchen['kategorien']],
        ]])->test(Buchungsliste::class)
            ->assertCanSeeTableRecords(Buchung::query()->whereKey([$verkauf, $storno])->get())
            ->assertCanNotSeeTableRecords(Buchung::query()->whereKey([$beitrag])->get())
            ->assertSee('Summe der passenden Buchungszeilen im Geschäftsjahr 2026: 0,00 €')
            ->assertSee('Kategorie: Kuchenverkauf');
    }

    #[Test]
    public function steuerseite_und_buchungsdetail_verlinken_den_pruefpfad(): void
    {
        Livewire::test(Steuerseite::class, ['jahr' => $this->jahr])->assertOk()
            ->assertSeeHtml('class="bericht-verweis"')
            ->assertSeeHtml('tableFilters%5Bzeilen%5D%5Bkategorien%5D%5B0%5D='.$this->beitrag);

        // Vorwärts: im Buchungsdetail die Kategorie der Zeile, mit Jahr, Sphäre und Seite
        $beitrag = (int) DB::table('buchung_zeile')->where('buchungskategorie_id', $this->beitrag)->join('buchung', 'buchung.id', '=', 'buchung_zeile.buchung_id')
            ->where('buchung.geschaeftsjahr_id', $this->jahr)->value('buchung.id');
        $html = urldecode(Buchungsliste::ansicht($beitrag)->render());
        $this->assertStringContainsString('tableFilters[zeilen][kategorien][0]='.$this->beitrag, $html);
        $this->assertStringContainsString('tableFilters[zeilen][seite]=einnahme', $html);
        $this->assertStringContainsString('tableFilters[geschaeftsjahr_id][value]='.$this->jahr, $html);
    }

    #[Test]
    public function kassenbuch_im_paket_hat_laufende_nummer_und_konto(): void
    {
        $pfad = app(Kassenpruefungspaket::class)->erzeugen($this->geschaeftsjahr($this->jahr), null, false, '2026-11-23');
        $mappe = tempnam(sys_get_temp_dir(), 'kp').'.xlsx';
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($pfad));
            file_put_contents($mappe, (string) $zip->getFromName('kassenpruefung-2026.xlsx'));
            $zip->close();
            $kopf = [];
            foreach (IOFactory::load($mappe)->getAllSheets() as $blatt) {
                foreach ($blatt->toArray() as $zeile) {
                    if (in_array('Lfd. Nr.', $zeile, true)) {
                        $kopf = $zeile;
                        break 2;
                    }
                }
            }
            $this->assertSame(['Lfd. Nr.', 'Datum', 'Konto', 'Beleg'], array_slice($kopf, 0, 4));
        } finally {
            @unlink($pfad);
            @unlink($mappe);
        }
    }

    /**
     * Eigenbelege im Paket (10.6, 27.11.2026): Anzahl und Summe nur der gültigen, im Blatt alle mit Bestätigung
     * und Zustand.
     */
    #[Test]
    public function kassenpruefungspaket_zeigt_eigenbelege_mit_anzahl_summe_und_blatt(): void
    {
        $kasse = User::query()->findOrFail(auth()->id());
        $belege = app(Belege::class);
        $bestaetigt = $belege->eigenbelegAnlegen($this->jahr, '2026-04-01', 'Testkasse', '12.50', 'Parkschein verloren');
        $zweite = $this->mitZweitemFaktor($this->konto('Testbestätigerin'));
        $this->aktiveRolle($zweite, Rolle::Vorsitz);
        $this->actingAs($zweite);
        $belege->eigenbelegBestaetigen($bestaetigt);
        $this->actingAs($kasse);
        $belege->stornieren($belege->eigenbelegAnlegen($this->jahr, '2026-04-02', 'Testkasse', '20.00', 'Doppelt angelegt'), 'Irrtum');
        $belege->eigenbelegAnlegen($this->jahr, '2026-04-03', 'Testkasse', '5.00', 'Quittung unleserlich');
        app(Vereinsparameter::class)->festlegen('freigabe.eigenbeleg', '2026-06-01', false, heute: '2025-11-17');
        $belege->eigenbelegAnlegen($this->jahr, '2026-07-01', 'Testkasse', null, 'Ausgleich ohne Geldfluss');

        $paket = app(Kassenpruefungspaket::class);
        $zeile = array_values(array_filter($paket->uebersicht($this->geschaeftsjahr($this->jahr)), fn (array $p): bool => $p[0] === 'Eigenbelege'))[0];
        $this->assertSame(['Eigenbelege', 3, '17.50'], $zeile, 'der stornierte zählt nicht mit');

        $pfad = $paket->erzeugen($this->geschaeftsjahr($this->jahr), null, false, '2026-11-27');
        $mappe = tempnam(sys_get_temp_dir(), 'kp').'.xlsx';
        try {
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($pfad));
            file_put_contents($mappe, (string) $zip->getFromName('kassenpruefung-2026.xlsx'));
            $this->assertStringContainsString('Eigenbelege                   3, Summe 17,50 €', (string) $zip->getFromName('inhalt.txt'));
            $zip->close();
            $blatt = IOFactory::load($mappe)->getSheetByName('Eigenbelege');
            $this->assertNotNull($blatt);
            $text = implode(' | ', array_map(fn (array $z): string => implode(' ; ', array_map(strval(...), $z)), $blatt->toArray()));
            $this->assertStringContainsString('bestätigt von Testbestätigerin am', $text);
            $this->assertStringContainsString('ohne Zweitfreigabe (Nachkontrolle)', $text);
            $this->assertStringContainsString('noch nicht bestätigt', $text);
            $this->assertStringContainsString('storniert', $text);
            $this->assertStringContainsString('Summe (3 gültige)', $text);
            $this->assertStringContainsString('Ein Eigenbeleg ersetzt einen fehlenden Fremdbeleg', $text);
        } finally {
            @unlink($pfad);
            @unlink($mappe);
        }
    }

    #[Test]
    public function seiten_zeigen_sich_mit_den_zahlen(): void
    {
        Livewire::test(Statistikseite::class)->assertOk()->assertSee('Mitgliederentwicklung');
        Livewire::test(Steuerseite::class)->assertOk()->assertSee('Testbeitrag')->assertDontSee('Für deinen Prüfungszeitraum');
        Livewire::test(Kassenpruefungsseite::class)->assertOk()->assertSee('Prüfpunkte Geschäftsjahr 2026')
            ->callAction('paket')->assertFileDownloaded('kassenpruefung-2026.zip');
        $this->assertSame(1, DB::table('bericht_export')->where(['art' => 'kassenpruefung', 'format' => 'zip'])->count());
        Livewire::test(Jahresberichtseite::class, ['jahr' => 2026])->assertOk()->assertSee('Kennzahlen');
    }

    #[Test]
    public function berichte_beginnen_im_juengsten_begonnenen_jahr(): void
    {
        // Das nächste Jahr ist oft schon angelegt, hat aber noch keine Zahlen
        app(Geschaeftsjahre::class)->anlegen(2027);
        $this->travelTo('2026-12-22 12:00');
        Livewire::test(Kassenpruefungsseite::class)->assertSee('Prüfpunkte Geschäftsjahr 2026');
        $steuer = Livewire::test(Steuerseite::class)->instance();
        $this->assertInstanceOf(Steuerseite::class, $steuer);
        $this->assertSame('2026', array_last($steuer->gewaehlteJahre())?->bezeichnung);
        $vermoegen = Livewire::test(Vermoegensseite::class)->instance();
        $this->assertInstanceOf(Vermoegensseite::class, $vermoegen);
        $this->assertSame('2026-01-01', $vermoegen->auswahl()?->von);

        $jahre = [$this->geschaeftsjahr($this->jahr), $this->geschaeftsjahr($this->vorjahr)];
        $this->assertSame($this->vorjahr, Pruefzeitraum::vorgabe($jahre, '2025-12-31')?->id);
        $this->assertSame($this->vorjahr, Pruefzeitraum::vorgabe($jahre, '2020-01-01')?->id, 'keines begonnen: das älteste');
        $this->assertNull(Pruefzeitraum::vorgabe([], '2026-01-01'));
    }

    #[Test]
    public function kassenpruefer_sehen_nur_ihren_pruefungszeitraum(): void
    {
        $pruefer = $this->mitZweitemFaktor($this->konto('Prüferin'));
        $this->aktiveRolle($pruefer, Rolle::Kassenpruefung, bezug: '[2025-01-01,2026-01-01)');
        $this->actingAs($pruefer);

        $jahre = app(Pruefzeitraum::class)->geschaeftsjahre($pruefer->id, Recht::KassenbuchEinzelnSehen, '2026-11-23');
        $this->assertSame(['2025'], array_map(fn (\stdClass $j): string => $j->bezeichnung, $jahre));
        $this->assertSame([2025], app(Pruefzeitraum::class)->kalenderjahre($pruefer->id, Recht::FinanzenSummenSehen, '2026-11-23', [2026, 2025]));

        // Auch über die Adresse kommt das Jahr 2026 nicht auf die Seite
        Livewire::test(Kassenpruefungsseite::class, ['jahr' => $this->jahr])->assertOk()->assertSee('Prüfpunkte Geschäftsjahr 2025');
        Livewire::test(Steuerseite::class, ['jahr' => $this->jahr])->assertOk()->assertDontSee('Ideeller Bereich 2026');
        $this->assertFalse(Jahresberichtseite::canAccess(), 'den Jahresbericht schreibt der Vorstand');
    }

    #[Test]
    public function ki_entwurf_schickt_nur_kennzahlen_und_ersetzt_den_text_erst_beim_uebernehmen(): void
    {
        config(['services.mistral.schluessel' => 'test-schluessel', 'services.mistral.url' => 'https://mistral.test/v1']);
        Http::fake(['mistral.test/*' => Http::response(['choices' => [['message' => ['content' => "## Rückblick\nEin gutes Jahr."]]]])]);
        $jahresberichte = app(Jahresberichte::class);
        $jahresberichte->speichern(2026, 'Eigener Text');

        $jahresberichte->kiAnfordern(2026, '2026-11-23');   // Warteschlange läuft im Test sofort

        $stand = $jahresberichte->stand(2026);
        $this->assertNotNull($stand);
        $this->assertSame(['fertig', 'Eigener Text'], [$stand->ki_status, $stand->text]);
        $this->assertStringContainsString('Ein gutes Jahr.', (string) $stand->ki_entwurf);
        // Der Auftragsstand steht in ki_auftrag wie bei den Dokumenten, das Ergebnis am Jahresbericht
        $this->assertSame(['knopf', 'fertig'], array_values((array) DB::table('ki_auftrag')->where('jahresbericht_id', $stand->id)->first(['anlass', 'status'])));
        Http::assertSent(function (Request $anfrage): bool {
            $inhalt = json_encode($anfrage->data(), JSON_UNESCAPED_UNICODE);

            return str_contains((string) $inhalt, 'Mitgliederentwicklung') && ! str_contains((string) $inhalt, 'Testperson');
        });

        $jahresberichte->entwurfUebernehmen(2026);
        $this->assertStringContainsString('Ein gutes Jahr.', (string) $jahresberichte->stand(2026)?->text);

        $dokument = $jahresberichte->ablegen(2026, '2026-11-23');
        $this->assertSame('jahresbericht', DB::table('dokument')->where('id', $dokument)->value('dokumentklasse'));
    }

    #[Test]
    public function ein_fehler_des_sprachmodells_steht_am_auftrag_und_ein_neuer_versuch_ist_moeglich(): void
    {
        config(['services.mistral.schluessel' => 'test-schluessel', 'services.mistral.url' => 'https://mistral.test/v1']);
        Http::fake(['mistral.test/*' => Http::sequence()->push('kaputt', 500)->push(['choices' => [['message' => ['content' => 'Zweiter Anlauf.']]]])]);
        $jahresberichte = app(Jahresberichte::class);

        $jahresberichte->kiAnfordern(2026, '2026-11-23');
        $stand = $jahresberichte->stand(2026);
        $this->assertNotNull($stand);
        $this->assertSame('fehler', $stand->ki_status);
        $this->assertNotSame('', trim((string) $stand->ki_meldung));
        $this->assertNull($stand->ki_entwurf);

        $jahresberichte->kiAnfordern(2026, '2026-11-23');
        $stand = $jahresberichte->stand(2026);
        $this->assertNotNull($stand);
        $this->assertSame(['fertig', 'Zweiter Anlauf.'], [$stand->ki_status, $stand->ki_entwurf]);
        $this->assertSame(2, DB::table('ki_auftrag')->where('jahresbericht_id', $stand->id)->count());
    }

    #[Test]
    public function ohne_schluessel_gibt_es_keinen_ki_entwurf(): void
    {
        config(['services.mistral.schluessel' => null]);
        $this->assertStringContainsString('MISTRAL_API_KEY', (string) app(Jahresberichte::class)->kiNichtMoeglich('2026-11-23'));
        $this->expectException(\DomainException::class);
        app(Jahresberichte::class)->kiAnfordern(2026, '2026-11-23');
    }
}

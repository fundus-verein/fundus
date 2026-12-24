<?php

declare(strict_types=1);

namespace Tests\Feature\Spenden;

use App\Berichte\Kassenpruefungspaket;
use App\Berichte\Statistik;
use App\Filament\Querverweise;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Filament\Seiten\Spenden\Bescheidliste;
use App\Filament\Seiten\Spenden\Bestaetigungsliste;
use App\Filament\Seiten\Spenden\Dauerspendenliste;
use App\Filament\Seiten\Spenden\Spendenliste;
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
use App\Kommunikation\Vorlagen;
use App\Partner\Partnerverwaltung;
use App\Spenden\Bescheide;
use App\Spenden\Dauerspenden;
use App\Spenden\Spenden;
use App\Spenden\Verrechnungen;
use App\Spenden\Zuwendungsbestaetigungen;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Action;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\Support\Kontextpflicht;
use Tests\TestCase;

/** Spenden und Zuwendungsbestätigungen (Fachkonzept Kapitel 9; I10, I29, I39, I49). Daten erfunden. */
final class SpendenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Spenden $spenden;

    private Zuwendungsbestaetigungen $bestaetigungen;

    private int $ida;

    private int $giro;

    private int $kategorie;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('dokumente');
        $this->travelTo('2027-02-10 10:00');
        $this->spenden = app(Spenden::class);
        $this->bestaetigungen = app(Zuwendungsbestaetigungen::class);
        app(Geschaeftsjahre::class)->anlegen(2026);
        app(Geschaeftsjahre::class)->anlegen(2027);
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2026-01-01', 'Testgiro');
        $this->kategorie = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Testspenden', Richtung::Einnahme, Sphaere::Ideell);
        $this->ida = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Spende'], anschrift: ['strasse' => 'Testweg', 'hausnummer' => '1', 'plz' => '68159', 'ort' => 'Mannheim']);
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);
        Filament::setCurrentPanel('verwaltung');
    }

    private function freigeben(string $vom = '2025-01-01'): void
    {
        app(Vereinsparameter::class)->festlegen('spenden.bestaetigung_freigegeben', '2020-01-01', true, grundlage: 'Beschluss (Test)', kommentar: 'Test', heute: '2020-01-01');
        app(Bescheide::class)->erfassen('freistellung', 'Mannheim', '38/1', $vom, (string) ((int) substr($vom, 0, 4) - 1), 'Förderung der Erziehung', null);
    }

    /** @return array{zeile: int, buchung: int} */
    private function einnahme(string $tag, string $betrag): array
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($this->giro, $tag, $betrag, ['verwendungszweck' => 'Spende']);
        $buchung = app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, $tag, 'Spende', [$umsatz], [new Buchungszeile($betrag, $this->kategorie, Sphaere::Ideell)]);

        return ['zeile' => (int) DB::table('buchung_zeile')->where('buchung_id', $buchung)->value('id'), 'buchung' => $buchung];
    }

    private function spende(string $tag = '2026-05-01', string $betrag = '500.00'): int
    {
        return $this->spenden->ausBuchung($this->einnahme($tag, $betrag)['zeile'], $this->ida);
    }

    /** @param  \Closure(): mixed  $schritt */
    private function scheitert(\Closure $schritt, string $text): void
    {
        try {
            DB::transaction(fn (): mixed => $schritt());
            $this->fail('hätte scheitern müssen: '.$text);
        } catch (\DomainException|QueryException $e) {
            $this->assertStringContainsString($text, $e->getMessage());
        }
    }

    #[Test]
    public function ohne_freigabe_und_ohne_gueltigen_bescheid_keine_bestaetigung(): void
    {
        $id = $this->spende();
        $this->scheitert(fn () => $this->bestaetigungen->einzeln($id), 'Finanzamt');
        $this->freigeben('2021-02-01');
        $this->scheitert(fn () => $this->bestaetigungen->einzeln($id), 'keinen gültigen Bescheid');
        $this->assertSame(1, app(Bescheide::class)->laeuftAb('2027-02-10'));
    }

    /** Audit 22.12.2026, N11: erst klicken, dann erfahren, was fehlt, und zwar nur einen Grund nach dem anderen */
    #[Test]
    public function der_knopf_bestaetigen_ist_ausgegraut_und_nennt_alles_was_fehlt(): void
    {
        $id = $this->spende();
        $grund = (string) $this->bestaetigungen->gesperrt(now()->toDateString());
        $this->assertStringContainsString('Wortlaut', $grund);
        $this->assertStringContainsString('keinen gültigen Bescheid', $grund);

        $zeile = TestAction::make('bestaetigen')->table((string) $id);
        Livewire::test(Spendenliste::class)->assertActionDisabled($zeile)
            ->assertActionExists($zeile, fn (Action $a): bool => $a->getTooltip() === $grund);
        Livewire::test(Bestaetigungsliste::class)->assertSee('Wortlaut')->assertSee('keinen gültigen Bescheid')
            ->assertActionDisabled('sammel')->assertActionDisabled('jahreslauf');
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->ida])->assertActionDisabled('bestaetigungAusstellen');

        $this->freigeben();
        $this->assertNull($this->bestaetigungen->gesperrt(now()->toDateString()));
        Livewire::test(Spendenliste::class)->assertActionEnabled($zeile);
        Livewire::test(Bestaetigungsliste::class)->assertActionEnabled('sammel');
    }

    #[Test]
    public function der_veranlagungszeitraum_nimmt_nur_jahre_an(): void
    {
        foreach (['2025' => true, '2023 bis 2025' => true, '2023-2025' => true, '2023–2025' => true, '38146/12345' => false, '2027' => false, '2025 bis 2023' => false, '1234' => false] as $text => $gilt) {
            $this->assertSame($gilt, Bescheide::istVeranlagung((string) $text, '2026-06-01'), (string) $text);
        }
        $this->scheitert(fn () => app(Bescheide::class)->erfassen('freistellung', 'Mannheim', '38/1', '2026-06-01', '38146/12345', 'Erziehung', null), 'Bitte ein Jahr');

        $this->anmelden(Rolle::Vorsitz, Rolle::Kasse);
        $angaben = ['art' => 'freistellung', 'finanzamt' => 'Mannheim', 'steuernummer' => '38/1', 'vom' => '2026-06-01', 'zwecke' => 'Erziehung'];
        Livewire::test(Bescheidliste::class)->mountAction('erfassen')->assertMountedActionModalSee('Endgültig erfassen')
            ->fillForm($angaben + ['veranlagung' => '38146/12345'])->callMountedAction()->assertHasActionErrors(['veranlagung'])
            ->fillForm(['veranlagung' => '2023 bis 2025'])->callMountedAction()->assertHasNoActionErrors();
        $this->assertSame('2023 bis 2025', DB::table('freistellungsbescheid')->value('veranlagung'));
    }

    #[Test]
    public function die_datenbank_prueft_alter_und_anzeige_selbst(): void
    {
        $this->freigeben();
        $b = $this->bestaetigungen->einzeln($this->spende());
        $alt = (array) DB::table('zuwendungsbestaetigung')->where('id', $b)->first();
        unset($alt['id']);
        $neu = Kontextpflicht::testaufbau(fn () => ['lfd' => 99, 'nummer' => 'X', 'dokument_id' => DB::table('dokument')->insertGetId(['titel' => 'x', 'eingangsweg' => 'System', 'eingangsdatum' => '2027-01-01', 'status' => 'neu'])] + $alt);
        $this->scheitert(fn () => DB::table('zuwendungsbestaetigung')->insert(['form' => 'elektronisch'] + $neu), 'angezeigt');
        $this->scheitert(fn () => DB::table('zuwendungsbestaetigung')->insert(['ausgestellt_am' => '2031-01-01'] + $neu), 'I39');
    }

    #[Test]
    public function jede_zuwendung_nur_einmal_und_fortlaufend_nummeriert(): void
    {
        $this->freigeben();
        $erste = $this->spende();
        $b = $this->bestaetigungen->einzeln($erste);
        $this->bestaetigungen->einzeln($this->spende('2026-06-01', '20.00'));
        $this->assertSame(['ZB-2027-0001', 'ZB-2027-0002'], DB::table('zuwendungsbestaetigung')->orderBy('lfd')->pluck('nummer')->all());
        $this->scheitert(fn () => $this->bestaetigungen->einzeln($erste), 'I10');
        $this->assertSame(2, DB::table('zuwendungsbestaetigung')->count(), 'Die gescheiterte Ausstellung verbraucht keine Nummer');

        $this->bestaetigungen->stornieren($b, 'Name falsch');
        $neu = $this->bestaetigungen->einzeln($erste);
        $this->assertSame('ZB-2027-0003', DB::table('zuwendungsbestaetigung')->where('id', $neu)->value('nummer'));
        $this->scheitert(fn () => DB::table('zuwendungsbestaetigung')->where('id', $neu)->update(['betrag' => '1.00']), 'permission denied');
    }

    #[Test]
    public function sammelbestaetigung_ohne_sachspenden(): void
    {
        $this->freigeben();
        $this->spende('2026-05-01', '100.00');
        $this->spende('2026-06-01', '50.50');
        $sach = $this->spenden->sachspende($this->ida, '2026-07-01', '300.00', 'Beamer, zwei Jahre alt', 'Rechnung und Marktpreis', 'privat');
        $this->assertSame('150.50', $this->bestaetigungen->jahresvorschau(2026)[0]['summe']);

        $b = $this->bestaetigungen->sammeln($this->ida, 2026);
        $this->assertSame(['sammel', '150.50'], array_values((array) DB::table('zuwendungsbestaetigung')->where('id', $b)->first(['art', 'betrag'])));
        $this->scheitert(fn () => DB::table('zuwendungsbestaetigung_position')->insert(['zuwendungsbestaetigung_id' => $b, 'spende_id' => $sach, 'datum' => '2026-07-01', 'betrag' => '300.00']), 'I49');
        $this->assertSame('sach', DB::table('zuwendungsbestaetigung')->where('id', $this->bestaetigungen->einzeln($sach))->value('art'));
        $this->scheitert(fn () => $this->bestaetigungen->sammeln($this->ida, 2027), 'abgeschlossene');
    }

    #[Test]
    public function storniertes_wird_nicht_bestaetigt_und_bestaetigtes_muss_berichtigt_werden(): void
    {
        $this->freigeben();
        $id = $this->spende();
        $this->bestaetigungen->einzeln($id);
        $this->assertSame(0, $this->bestaetigungen->zuBerichtigen());
        $this->spenden->stornieren($id, 'Rücküberweisung');
        $this->assertSame(1, $this->bestaetigungen->zuBerichtigen());

        $zweite = $this->spende('2026-08-01', '10.00');
        $this->spenden->stornieren($zweite, 'Irrtum');
        $this->scheitert(fn () => $this->bestaetigungen->einzeln($zweite), 'I29');
    }

    #[Test]
    public function spenden_stehen_in_statistik_und_kassenpruefungspaket_mit_abgleich(): void
    {
        $this->freigeben();
        $erste = $this->spende('2026-05-01', '500.00');
        $this->spende('2026-06-01', '20.00');
        $this->bestaetigungen->einzeln($erste);

        // Statistik nur mit Summen: zwei Spenden 2026, die Bestätigung zählt im Ausstellungsjahr 2027
        $t = app(Statistik::class)->spenden([2026, 2027]);
        $zeile = fn (string $name): array => array_values(array_filter($t->zeilen, fn (array $z): bool => $z[0] === $name))[0];
        $this->assertSame(['Spenden', 2, 0], $zeile('Spenden'));
        $this->assertSame(['Spenden gesamt', '520.00', '0'], $zeile('Spenden gesamt'));
        $this->assertSame(['Zuwendungsbestätigungen', 0, 1], $zeile('Zuwendungsbestätigungen'));

        // Kassenprüfung 2027: die Bestätigung mit Partnernummer statt Namen, Abgleich ohne Befund
        $jahr = DB::selectOne("select id, bezeichnung, lower(zeitraum)::text as beginn, (upper(zeitraum) - 1)::text as ende from geschaeftsjahr where bezeichnung = '2027'");
        $paket = app(Kassenpruefungspaket::class);
        $this->assertContains(['Zuwendungsbestätigungen', 1], $paket->uebersicht($jahr));
        $this->assertContains(['Auffälligkeiten bei Spenden', 0], $paket->uebersicht($jahr));
        $blatt = (fn (\stdClass $j) => $this->spenden($j))->call($paket, $jahr);
        $this->assertSame('ZB-2027-0001', $blatt->tabellen[1]->zeilen[0][0]);
        $this->assertSame((string) DB::table('partner')->where('id', $this->ida)->value('partnernummer'), $blatt->tabellen[1]->zeilen[0][2]);
        $this->assertStringNotContainsString('Spende', implode(' ', array_map('strval', $blatt->tabellen[1]->zeilen[0])), 'kein Name im Paket');

        // Eine bestätigte Spende wird storniert: Der Abgleich zeigt es, bis die Bestätigung berichtigt ist
        $this->spenden->stornieren($erste, 'Rücküberweisung');
        $this->assertContains(['Auffälligkeiten bei Spenden', 1], $paket->uebersicht($jahr));
        $blatt = (fn (\stdClass $j) => $this->spenden($j))->call($paket, $jahr);
        $this->assertStringContainsString('später storniert', (string) $blatt->tabellen[2]->zeilen[0][1]);
    }

    #[Test]
    public function eine_einnahme_ist_hoechstens_eine_spende(): void
    {
        $zeile = $this->einnahme('2026-05-01', '10.00')['zeile'];
        $erste = $this->spenden->ausBuchung($zeile, null);
        $this->scheitert(fn () => $this->spenden->ausBuchung($zeile, $this->ida), 'schon als Spende');
        $this->scheitert(fn () => $this->bestaetigungen->einzeln($erste), 'anonyme');
    }

    #[Test]
    public function ausgebliebene_rate_faellt_auf(): void
    {
        $dauer = app(Dauerspenden::class);
        $id = $dauer->vereinbaren($this->ida, '2027-01-01', '5.00', 'monatlich', null);
        $this->assertSame(1, $dauer->ausgeblieben('2027-02-10'));
        $this->spenden->ausBuchung($this->einnahme('2027-02-01', '5.00')['zeile'], $this->ida, vereinbarungId: $id);
        $this->assertSame(0, $dauer->ausgeblieben('2027-02-10'));
    }

    #[Test]
    public function betrag_in_worten(): void
    {
        $this->assertSame('eintausendzweihundertfünfzig Euro', Zuwendungsbestaetigungen::inWorten('1250.00'));
        $this->assertSame('ein Euro und fünfzig Cent', Zuwendungsbestaetigungen::inWorten('1.50'));
    }

    #[Test]
    public function partneransicht_zeigt_spenden_und_erfasst_bestaetigt_dankt(): void
    {
        // Abkürzung A7: Gruppe „Spenden“ in der Übersicht der Partneransicht
        $this->freigeben();
        $ansicht = fn () => Livewire::test(PartnerAnsicht::class, ['partner' => $this->ida]);
        $ansicht()->assertSee('Keine erfasst.')->assertActionVisible('spendeErfassen')->assertActionHidden('spendeDanken')
            ->assertDontSeeHtml("mountAction('spendeDanken')");
        $this->spende('2026-05-01', '120.00');
        $neu = $this->einnahme('2027-01-15', '30.00');

        $ansicht()->assertOk()->assertSee('Summe je Jahr')->assertSee('2026:')->assertSee('120,00 €')->assertSee('nicht bestätigt')
            ->callAction('spendeErfassen', ['zeile' => $neu['zeile']])
            ->assertHasNoActionErrors()->assertNotified('Gespeichert');
        $this->assertSame($this->ida, (int) DB::table('spende')->where('buchung_zeile_id', $neu['zeile'])->value('partner_id'));

        $ansicht()->assertSee('2027:')->assertSee('30,00 €')
            ->callAction('bestaetigungAusstellen', ['jahr' => 2026])
            ->assertHasNoActionErrors()->assertNotified('Ausgestellt');
        $nummer = (string) DB::table('zuwendungsbestaetigung')->where('partner_id', $this->ida)->value('nummer');
        $this->anmelden(Rolle::Schriftfuehrung);
        app(Vorlagen::class)->anlegen('spendendank', 'beide', '2026-01-01', 'Dank', 'Danke', 'Danke, {{name}}!');
        $this->anmelden(Rolle::Kasse);
        $ansicht()->assertSee($nummer)->assertSee('gültig')->assertSee('bestätigt '.$nummer)
            ->callAction('spendeDanken')->assertNotified('Dank im Ausgang');
        $this->assertTrue(DB::table('nachricht')->where('partner_id', $this->ida)->where('zweck', 'spendendank')->exists());
        $ansicht()->assertActionHidden('spendeDanken');

        // Ohne „Kassenbuch einzeln sehen“ keine Gruppe; die Mitgliederverwaltung sieht die Person, aber keine Spenden
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $ansicht()->assertOk()->assertDontSee('Summe je Jahr')->assertActionHidden('spendeErfassen');
    }

    #[Test]
    public function die_masken_oeffnen_sich_und_das_pdf_entsteht(): void
    {
        $this->freigeben();
        $this->spende();
        // Der Spendername führt zur Partneransicht (Abkürzung A4)
        $link = 'href="'.e(PartnerAnsicht::getUrl(['partner' => $this->ida])).'"';
        Livewire::test(Spendenliste::class)->assertOk()->assertSee('Ida Spende')->assertSeeHtml($link);
        $this->bestaetigungen->sammeln($this->ida, 2026);
        foreach ([Bestaetigungsliste::class, Dauerspendenliste::class, Bescheidliste::class] as $seite) {
            Livewire::test($seite)->assertOk();
        }
        Livewire::test(Bestaetigungsliste::class)->assertSeeHtml($link);
        $this->assertSame('application/pdf', DB::table('dokument_version')->orderByDesc('id')->value('mime'));
    }

    #[Test]
    public function sachspende_wird_ohne_geldfluss_verrechnet_und_beim_storno_aufgehoben(): void
    {
        $verrechnungen = app(Verrechnungen::class);
        $aufwand = app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Testmaterial', Richtung::Ausgabe, Sphaere::Ideell);
        $sach = $this->spenden->sachspende($this->ida, '2026-07-01', '300.00', 'Beamer', 'Rechnung', 'privat');
        $this->assertSame(1, $verrechnungen->offen());
        $this->assertSame(['einnahme' => null, 'ausgabe' => null], $verrechnungen->zuletzt('sach'));

        $buchung = $verrechnungen->buchen($sach, $this->kategorie, $aufwand);
        $this->assertSame('Verrechnung', DB::table('buchung')->where('id', $buchung)->value('buchungsart'));
        $this->assertSame(['-300.00', '300.00'], DB::table('buchung_zeile')->where('buchung_id', $buchung)->orderBy('betrag')->pluck('betrag')->all());
        $this->assertSame(1, DB::table('belegverknuepfung')->where('buchung_id', $buchung)->count());
        $this->assertSame(0, $verrechnungen->offen());
        $this->assertSame(['einnahme' => $this->kategorie, 'ausgabe' => $aufwand], $verrechnungen->zuletzt('sach'));
        $this->scheitert(fn () => $verrechnungen->buchen($sach, $this->kategorie, $aufwand), 'schon eine Verrechnungsbuchung');

        // Verworfen im Kassenbuch: wieder offen; Storno der Spende verwirft die neue Buchung mit
        app(Buchungen::class)->verwerfen($buchung, 'Test');
        $this->assertSame(1, $verrechnungen->offen());
        $neu = $verrechnungen->buchen($sach, $this->kategorie, $aufwand);
        $this->spenden->stornieren($sach, 'Doppelt');
        $this->assertFalse(DB::table('buchung')->where('id', $neu)->exists());
        $this->assertSame(0, $verrechnungen->offen());

        $geld = $this->spende();
        $this->scheitert(fn () => $verrechnungen->buchen($geld, $this->kategorie, $aufwand), 'Sach- und Aufwandsspenden');
        Livewire::test(Spendenliste::class)->callAction('sachspende', ['partner' => $this->ida, 'datum' => '2026-08-01', 'wert' => '50,00', 'sache' => 'Bücher', 'nachweis' => 'Marktwert', 'vermoegen' => 'privat',
            'verrechnen' => true, 'einnahme' => $this->kategorie, 'ausgabe' => $aufwand])->assertHasNoActionErrors()->assertNotified('Gespeichert')
            ->assertSee('Wertnachweis: Marktwert')->assertSee('Sache: Bücher');
        $this->assertSame(1, DB::table('spende_verrechnung')->count());
    }

    #[Test]
    public function spenden_und_buchungen_lassen_sich_auf_einen_partner_einschraenken(): void
    {
        // Verknüpfungen V4 (6.12.2026): ?partner=… über die Adresse, Knopf „Nur: Name ×“ hebt ihn auf
        $this->spende();
        $otto = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Otto', 'nachname' => 'Anders']);
        $this->spenden->ausBuchung($this->einnahme('2026-06-01', '20.00')['zeile'], $otto);

        Livewire::withQueryParams(['partner' => $otto])->test(Spendenliste::class)
            ->assertSee('Otto Anders')->assertDontSee('Ida Spende')->assertSee('Nur: Otto Anders')
            ->callTableAction('nurPartnerAufheben')->assertSee('Ida Spende')->assertSee('Otto Anders');
        Livewire::withQueryParams(['partner' => $this->ida])->test(Buchungsliste::class)
            ->assertSee('500,00')->assertDontSee('20,00 €');
        $this->assertStringContainsString('partner='.$this->ida, (string) Querverweise::nurPartner(Spendenliste::class, $this->ida));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Beitraege;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Guthaben;
use App\Beitraege\Mitgliedskonto;
use App\Beitraege\Zahlungseingaenge;
use App\Filament\Arbeitslisten;
use App\Filament\Querverweise;
use App\Filament\Seiten\BeitraegeUndLastschrift\Zahlungseingangsliste;
use App\Filament\Seiten\Kassenbuch\Buchungsliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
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
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Lastschriftlaeufe;
use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Mitgliedsnummer;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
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

/** Überweisungen und Barzahlungen offenen Forderungen zuordnen (Fachkonzept 7.5, E-34) */
final class ZahlungseingaengeTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Zahlungseingaenge $eingaenge;

    private int $art;

    private int $mitgliedsart;

    private int $kasse;

    private int $girokonto;

    private int $jahr;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->eingaenge = app(Zahlungseingaenge::class);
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
        $this->girokonto = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2020-01-01', 'Vereinskonto (Test)', 'DE02120300000000202051', 'BYLADEM1001');
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2026);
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

    /** @param  array<string, string|null>  $angaben */
    private function eingang(string $betrag, array $angaben, ?int $konto = null, bool $buchen = true): int
    {
        $umsatz = app(Kontoumsaetze::class)->erfassen($konto ?? $this->girokonto, '2026-12-07', $betrag, $angaben);
        if ($buchen) {
            $kategorie = DB::table('buchungskategorie_zustand')->where('bezeichnung', 'Beiträge (Test)')->value('buchungskategorie_id')
                ?? app(Buchungskategorien::class)->mitSphaere('2026-01-01', 'Beiträge (Test)', Richtung::Einnahme, Sphaere::Ideell);
            app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, '2026-12-07', 'Beitrag', [$umsatz], [new Buchungszeile($betrag, (int) $kategorie, Sphaere::Ideell)]);
        }

        return $umsatz;
    }

    #[Test]
    public function vorschlag_nach_nummer_iban_name_und_betrag(): void
    {
        $sommer = $this->mitglied('Sommer', 'DE89370400440532013000');
        $winter = $this->mitglied('Winter');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);

        // Nummer und Name im Zweck, IBAN des Zahlers, Betrag passt: Sommer ganz oben
        $u = $this->eingang('24.00', ['gegenpartei_name' => 'ERIKA SOMMER', 'gegenpartei_iban' => 'DE89370400440532013000', 'verwendungszweck' => "Beitrag 2026 Mitglied {$sommer['nummer']}"]);
        $v = $this->eingaenge->vorschlaege($u);
        $this->assertSame($this->forderung($sommer['mitgliedschaft']), $v[0]['forderung_id']);
        $this->assertSame(105, $v[0]['punkte']);
        $this->assertSame(['Mitgliedsnummer im Verwendungszweck', 'IBAN des Zahlers', 'Name', 'Betrag passt'], $v[0]['gruende']);
        $this->assertCount(1, $v);

        // Nur der Name, mit Umlaut anders geschrieben: Winter; ein Betrag allein ist kein Vorschlag
        $u2 = $this->eingang('24.00', ['gegenpartei_name' => 'Familie Winter', 'verwendungszweck' => 'Foerderverein']);
        $this->assertSame([$this->forderung($winter['mitgliedschaft'])], array_column($this->eingaenge->vorschlaege($u2), 'forderung_id'));
        $u3 = $this->eingang('24.00', ['gegenpartei_name' => 'Unbekannt', 'verwendungszweck' => 'Spende']);
        $this->assertSame([], $this->eingaenge->vorschlaege($u3));

        // Liste: Eingänge mit Rest; Vorschläge je Eingang
        $offen = $this->eingaenge->offen('2026-12-01', '2026-12-31');
        $this->assertSame([$u3, $u2, $u], array_map(fn (\stdClass $e): int => (int) $e->id, $offen));
        $this->assertSame([], $this->eingaenge->vorschlaegeFuer($offen)[$u3]);

        // Suche von Hand
        $this->assertSame([$this->forderung($winter['mitgliedschaft'])], array_keys($this->eingaenge->suchen('winter')));
    }

    #[Test]
    public function teilzahlung_rest_und_aufheben(): void
    {
        $m = $this->mitglied('Herbst');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $forderung = $this->forderung($m['mitgliedschaft']);
        $u = $this->eingang('30.00', ['gegenpartei_name' => 'Erika Herbst']);

        // Teilzahlung: 10 €, offen bleiben 14 €, am Umsatz 20 €
        $erste = $this->eingaenge->zuordnen($this->kasse, $u, $forderung, '10.00');
        $this->assertSame('14.00', $this->eingaenge->offenerBetrag($forderung));
        $this->assertSame('20.00', $this->eingaenge->offen('2026-12-01', '2026-12-31')[0]->rest);
        $this->assertSame('ueberweisung', DB::table('zahlung')->where('id', $erste)->value('zahlweg'));

        // Mehr als offen lehnt die Datenbank ab
        try {
            DB::beginTransaction();
            $this->eingaenge->zuordnen($this->kasse, $u, $forderung, '20.00');
            $this->fail('mehr als offen');
        } catch (QueryException $e) {
            $this->assertStringContainsString('nur noch über 14.00 € offen', $e->getMessage());
        } finally {
            DB::rollBack();
        }

        $this->eingaenge->zuordnen($this->kasse, $u, $forderung, '14.00');
        $this->assertSame('0.00', $this->eingaenge->offenerBetrag($forderung));

        // Aufheben mit Grund: wieder 10 € offen, die Zahlung bleibt mit Aufhebung stehen
        $this->eingaenge->aufheben($this->kasse, $erste, 'falsches Mitglied (Test)');
        $this->assertSame('10.00', $this->eingaenge->offenerBetrag($forderung));
        $aufgehoben = collect($this->eingaenge->zuordnungen([$u])[$u])->firstWhere('id', $erste);
        $this->assertNotNull($aufgehoben);
        $this->assertTrue($aufgehoben->aufgehoben);
        $this->expectExceptionMessage('schon aufgehoben');
        $this->eingaenge->aufheben($this->kasse, $erste, 'noch einmal');
    }

    #[Test]
    public function regeln_fuer_die_zuordnung(): void
    {
        $m = $this->mitglied('Fruehling');
        $einzug = $this->mitglied('Einzug', 'DE89370400440532013000', 'lastschrift');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $forderung = $this->forderung($m['mitgliedschaft']);

        // Ungebucht: erst ins Kassenbuch
        $ungebucht = $this->eingang('24.00', [], buchen: false);
        try {
            $this->eingaenge->zuordnen($this->kasse, $ungebucht, $forderung, '24.00');
            $this->fail('ungebucht');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('zuerst im Kassenbuch buchen', $e->getMessage());
        }

        // Forderung im offenen Lastschriftlauf: nicht hier, und auch kein Vorschlag
        Carbon::setTestNow('2026-11-18 10:00:00');
        app(Lastschriftlaeufe::class)->erstellen($this->kasse, '2026-12-07', '2026-12-31');
        Carbon::setTestNow('2026-12-10 10:00:00');
        $u = $this->eingang('24.00', ['gegenpartei_name' => 'Erika Einzug']);
        $this->assertSame([], $this->eingaenge->vorschlaege($u));
        try {
            $this->eingaenge->zuordnen($this->kasse, $u, $this->forderung($einzug['mitgliedschaft']), '24.00');
            $this->fail('im Lauf');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('offenen Lastschriftlauf', $e->getMessage());
        }

        // Barkasse: Zahlweg bar
        $bar = app(Geldkonten::class)->anlegen(Kontoart::Barkasse, '2020-01-01', 'Handkasse (Test)');
        $z = $this->eingaenge->zuordnen($this->kasse, $this->eingang('24.00', [], $bar), $forderung, '24.00');
        $this->assertSame('bar', DB::table('zahlung')->where('id', $z)->value('zahlweg'));

        // Lastschriftzahlungen hebt nur die Rücklastschrift auf
        $this->assertSame(0, DB::table('zahlung')->where('zahlweg', 'lastschrift')->count());
        $this->expectExceptionMessage('Betrag ist größer als null');
        $this->eingaenge->zuordnen($this->kasse, $u, $forderung, '0.00');
    }

    #[Test]
    public function seite_und_arbeitsliste(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $m = $this->mitglied('Seitenfall');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $u = $this->eingang('24.00', ['gegenpartei_name' => 'Erika Seitenfall', 'verwendungszweck' => 'Beitrag']);
        $this->eingang('50.00', ['gegenpartei_name' => 'Spender', 'verwendungszweck' => 'Spende Schulfest']);
        $this->anmelden(Rolle::Kasse);

        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(1, $liste['Zahlungseingänge zuordnen']['anzahl']);

        Livewire::test(Zahlungseingangsliste::class)
            ->assertSee('Erika Seitenfall')
            ->assertDontSee('Spende Schulfest')
            ->callAction(TestAction::make('zuordnen')->table((string) $u), ['forderung' => $this->forderung($m['mitgliedschaft']), 'betrag' => '24,00'])
            ->assertNotified('Zahlung zugeordnet')
            ->assertDontSee('Erika Seitenfall');
        $this->assertSame('0.00', $this->eingaenge->offenerBetrag($this->forderung($m['mitgliedschaft'])));

        // In „alle“ steht auch der ganz zugeordnete Eingang; dort lässt sich die Zuordnung aufheben
        $zahlung = (int) DB::table('zahlung')->where('kontoumsatz_id', $u)->value('id');
        // Nach der Zuordnung ist der Zahler bekannt: sein Name führt zur Partneransicht (Abkürzung A4)
        Livewire::test(Zahlungseingangsliste::class, ['alle' => true])
            ->assertSee('Spende Schulfest')
            ->assertSeeHtml('href="'.e(PartnerAnsicht::getUrl(['partner' => $m['partner']])).'"')
            ->callAction(TestAction::make('aufheben')->table((string) $u), ['zahlung' => 'z'.$zahlung, 'grund' => 'falsches Mitglied (Test)'])
            ->assertNotified('Zuordnung aufgehoben')
            ->assertSee('1 Zuordnung aufgehoben')->assertSee('aufgehoben von Testperson am')->assertSee('falsches Mitglied (Test)');
        $this->assertSame('24.00', $this->eingaenge->offenerBetrag($this->forderung($m['mitgliedschaft'])));
    }

    #[Test]
    public function in_der_buchungsansicht_zuordnen(): void
    {
        // 27.11.2026: Beitragszahlung direkt im Fenster der Buchung zuordnen, derselbe Dialog wie unter Zahlungseingänge
        Filament::setCurrentPanel('verwaltung');
        $m = $this->mitglied('Fensterfall');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $forderung = $this->forderung($m['mitgliedschaft']);
        $u = $this->eingang('30.00', ['gegenpartei_name' => 'Erika Fensterfall', 'verwendungszweck' => "Beitrag {$m['nummer']}"]);
        $buchung = (int) DB::table('buchung_kontoumsatz')->where('kontoumsatz_id', $u)->value('buchung_id');
        $this->anmelden(Rolle::Kasse);

        $this->assertSame(['rest' => '30.00', 'texte' => []], $this->eingaenge->stand($u));
        $innen = [TestAction::make('ansehen')->table($buchung), TestAction::make('beitragZuordnen')->arguments(['umsatz' => $u])];
        Livewire::test(Buchungsliste::class)
            ->mountAction($innen)
            // Vorschlag und Betrag wie unter Zahlungseingänge: die Forderung des Mitglieds, so viel wie dort offen ist
            ->assertSchemaStateSet(['forderung' => $forderung, 'betrag' => '24,00'], 'mountedActionSchema1')
            ->callMountedAction()
            ->assertNotified('Zahlung zugeordnet')
            ->assertActionMounted(TestAction::make('ansehen')->table($buchung));
        $this->assertSame('0.00', $this->eingaenge->offenerBetrag($forderung));
        $this->assertSame(['rest' => '6.00', 'texte' => ['Erika Fensterfall, '.DB::table('forderung')->where('id', $forderung)->value('bezug').': 24,00 €']],
            $this->eingaenge->stand($u));

        // Das Fenster nennt Zuordnung und Rest
        Livewire::test(Buchungsliste::class)->mountAction(TestAction::make('ansehen')->table($buchung))
            ->assertMountedActionModalSee('Erika Fensterfall')
            ->assertMountedActionModalSee('6,00 € nicht zugeordnet');

        // Ein Ausgang wird nie zugeordnet; ein fremder Umsatz aus dem Browser auch nicht
        $this->assertNull($this->eingaenge->stand($this->eingang('-5.00', ['gegenpartei_name' => 'Bank'])));
        Livewire::test(Buchungsliste::class)
            ->assertActionHidden([TestAction::make('ansehen')->table($buchung), TestAction::make('beitragZuordnen')->arguments(['umsatz' => $u + 1])]);
    }

    #[Test]
    public function ueberzahlung_als_guthaben_und_verrechnung(): void
    {
        $m = $this->mitglied('Ueberzahler');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $forderung2026 = $this->forderung($m['mitgliedschaft']);
        $guthaben = app(Guthaben::class);

        // 50 € auf 24 € offen: 24 € Zahlung, 26 € Guthaben
        $u = $this->eingang('50.00', ['gegenpartei_name' => 'Erika Ueberzahler']);
        $this->eingaenge->zuordnen($this->kasse, $u, $forderung2026, '24.00');
        $g = $guthaben->vermerken($this->kasse, $u, $m['partner'], '26.00', 'zwei Jahre im Voraus (Test)');
        $this->assertSame([], $this->eingaenge->offen('2026-12-01', '2026-12-31'));
        $this->assertSame('26.00', app(Mitgliedskonto::class)->fuerPartner($m['partner'], '2026-12-10')['guthaben']);

        // Mehr als der Eingang hergibt: Datenbank lehnt ab
        try {
            DB::beginTransaction();
            $guthaben->vermerken($this->kasse, $u, $m['partner'], '0.01');
            $this->fail('mehr als der Eingang');
        } catch (QueryException $e) {
            $this->assertStringContainsString('passen nicht mehr hinein', $e->getMessage());
        } finally {
            DB::rollBack();
        }

        // Noch keine offene Forderung: kein Vorschlag. Nächstes Jahr: 24 € verrechnet, 2 € bleiben
        $this->assertSame([], $guthaben->vorschlaege());
        Carbon::setTestNow('2027-12-10 10:00:00');
        app(Geschaeftsjahre::class)->anlegen(2027);
        $fremd = $this->mitglied('Fremd');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2027, null);
        $forderung2027 = (int) DB::table('forderung')->where('mitgliedschaft_id', $m['mitgliedschaft'])->where('id', '<>', $forderung2026)->value('id');
        $this->assertSame([[$g, $forderung2027, '24.00']], array_map(fn (array $v): array => [$v['guthaben_id'], $v['forderung_id'], $v['betrag']], $guthaben->vorschlaege()));
        $this->assertSame(1, $guthaben->verrechnenNachVorschlag($this->kasse, [$g]));
        $this->assertSame('0.00', $this->eingaenge->offenerBetrag($forderung2027));
        $this->assertSame('2.00', app(Mitgliedskonto::class)->fuerPartner($m['partner'], '2027-12-10')['guthaben']);
        $this->assertSame([], $guthaben->vorschlaege());

        // Nur Forderungen desselben Partners; aufheben erst ohne Verrechnung
        try {
            DB::beginTransaction();
            $guthaben->verrechnen($this->kasse, $g, $this->forderung($fremd['mitgliedschaft']), '2.00');
            $this->fail('fremde Forderung');
        } catch (QueryException $e) {
            $this->assertStringContainsString('desselben Partners', $e->getMessage());
        } finally {
            DB::rollBack();
        }
        try {
            DB::beginTransaction();
            $guthaben->aufheben($this->kasse, $g, 'Test');
            $this->fail('aufheben trotz Verrechnung');
        } catch (QueryException $e) {
            $this->assertStringContainsString('schon etwas verrechnet', $e->getMessage());
        } finally {
            DB::rollBack();
        }
        $verrechnung = (int) DB::table('zahlung')->where('guthaben_id', $g)->value('id');
        $this->eingaenge->aufheben($this->kasse, $verrechnung, 'falsch verrechnet (Test)');
        $guthaben->aufheben($this->kasse, $g, 'falsch vermerkt (Test)');
        $this->assertSame('0.00', app(Mitgliedskonto::class)->fuerPartner($m['partner'], '2027-12-10')['guthaben']);
        $this->assertSame('26.00', $this->eingaenge->offen('2026-12-01', '2026-12-31')[0]->rest);
    }

    #[Test]
    public function guthaben_ueber_die_seite(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $m = $this->mitglied('Seitenguthaben');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $u = $this->eingang('30.00', ['gegenpartei_name' => 'Erika Seitenguthaben']);
        $this->eingaenge->zuordnen($this->kasse, $u, $this->forderung($m['mitgliedschaft']), '24.00');
        $this->anmelden(Rolle::Kasse);

        // Teilweise zugeordnet: bleibt auch ohne Vorschlag sichtbar, Zahler vorbelegt
        Livewire::test(Zahlungseingangsliste::class)
            ->assertSee('Erika Seitenguthaben')
            ->callAction(TestAction::make('guthaben')->table((string) $u), ['partner' => $m['partner'], 'betrag' => '6,00'])
            ->assertNotified('Guthaben vermerkt');
        $this->assertSame('6.00', app(Mitgliedskonto::class)->fuerPartner($m['partner'], '2026-12-10')['guthaben']);
    }

    #[Test]
    public function das_mitgliedskonto_fuehrt_zur_zahlung_und_zu_den_gefilterten_listen(): void
    {
        // Verknüpfungen V3 (6.12.2026): je Forderung Zahlung mit Tag und Link auf die Buchung, Kopf mit gefilterten Listen
        Filament::setCurrentPanel('verwaltung');
        $m = $this->mitglied('Kontolink');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $forderung = $this->forderung($m['mitgliedschaft']);
        $u = $this->eingang('24.00', ['gegenpartei_name' => 'Erika Kontolink']);
        $this->eingaenge->zuordnen($this->kasse, $u, $forderung, '24.00');

        $konto = app(Mitgliedskonto::class)->fuerPartner($m['partner'], '2026-12-07');
        $zahlung = $konto['forderungen'][0]['wege']['zahlungen'][0];
        $this->assertSame(['ueberweisung', '2026-12-07', '24.00'], [$zahlung->zahlweg, $zahlung->tag, $zahlung->betrag]);
        $this->assertNotNull($zahlung->buchung_id);

        $this->anmelden(Rolle::Kasse);
        $this->get(PartnerAnsicht::getUrl(['partner' => $m['partner']]))->assertOk()
            ->assertSee('Überweisung 07.12.2026 24,00')
            ->assertSee(e(Querverweise::buchung((int) $zahlung->buchung_id)), false)
            ->assertSee(e(Zahlungseingangsliste::getUrl(['partner' => $m['partner'], 'alle' => 1])), false);
    }

    #[Test]
    public function zahlung_vom_mitglied_aus_zuordnen(): void
    {
        // Verknüpfungen V5 (6.12.2026): passende Eingänge an der Forderung, der mit Name und Betrag zuerst
        Filament::setCurrentPanel('verwaltung');
        $m = $this->mitglied('Anrufer');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $forderung = $this->forderung($m['mitgliedschaft']);
        $fremd = $this->eingang('80.00', ['gegenpartei_name' => 'Jemand Anderes']);
        $passend = $this->eingang('24.00', ['gegenpartei_name' => 'Erika Anrufer', 'verwendungszweck' => 'Beitrag']);

        $eingaenge = $this->eingaenge->eingaengeFuer($forderung);
        $this->assertSame([$passend, $fremd], array_column($eingaenge, 'kontoumsatz_id'));

        $this->anmelden(Rolle::Kasse);
        Livewire::test(PartnerAnsicht::class, ['partner' => $m['partner']])
            ->mountAction(TestAction::make('forderungZahlungZuordnen')->arguments(['forderung' => $forderung]))
            ->assertMountedActionModalSee('offen 24,00')
            ->setActionData(['umsatz' => $passend, 'betrag' => '24,00'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Zahlung zugeordnet');
        $this->assertSame('0.00', $this->eingaenge->offenerBetrag($forderung));
    }

    #[Test]
    public function festgeschriebene_buchungen_ohne_vorschlag_aber_von_hand(): void
    {
        // 10.12.2026: eine festgeschriebene Spende („Förderung Schulleben“) stand als Vorschlag in der Liste.
        // Festgeschriebenes bekommt keinen Vorschlag mehr; von Hand zuordnen geht weiter (7.5).
        Filament::setCurrentPanel('verwaltung');
        $m = $this->mitglied('Schulfest');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $forderung = $this->forderung($m['mitgliedschaft']);
        $u = $this->eingang('24.00', ['gegenpartei_name' => 'Erika Schulfest', 'verwendungszweck' => "Beitrag {$m['nummer']}"]);
        $this->assertCount(1, $this->eingaenge->vorschlaege($u));

        $this->anmelden(Rolle::Kasse);
        $pfad = (string) tempnam(sys_get_temp_dir(), 'beleg');
        file_put_contents($pfad, "%PDF-1.4\n% Kontoauszug\n%%EOF\n");
        $beleg = app(Belege::class)->mitDateiAnlegen($this->jahr, 'kontoauszug', '2026-12-07', $pfad, 'auszug.pdf', betrag: '24.00');
        unlink($pfad);
        $buchung = (int) DB::table('buchung_kontoumsatz')->where('kontoumsatz_id', $u)->value('buchung_id');
        app(Belege::class)->verknuepfen($beleg, $buchung);
        app(Buchungen::class)->festschreiben([$buchung]);

        // Kein Vorschlag, weder einzeln noch in der Liste noch in der Arbeitsliste
        $this->assertSame([], $this->eingaenge->vorschlaege($u));
        $offen = $this->eingaenge->offen('2026-12-01', '2026-12-31');
        $this->assertTrue($offen[0]->festgeschrieben);
        $this->assertSame([], $this->eingaenge->vorschlaegeFuer($offen)[$u]);
        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(0, $liste['Zahlungseingänge zuordnen']['anzahl']);
        Livewire::test(Zahlungseingangsliste::class)->assertDontSee('Erika Schulfest');

        // Am Mitgliedskonto steht der Eingang weiter zur Wahl, nur ohne Punkte
        $this->assertSame([[$u, 0]], array_map(fn (array $e): array => [$e['kontoumsatz_id'], $e['punkte']], $this->eingaenge->eingaengeFuer($forderung)));

        // Von Hand unter „alle“: geht, die Buchung bleibt unverändert festgeschrieben
        Livewire::test(Zahlungseingangsliste::class, ['alle' => true])
            ->assertSee('festgeschrieben, nur von Hand')
            ->callAction(TestAction::make('zuordnen')->table((string) $u), ['forderung' => $forderung, 'betrag' => '24,00'])
            ->assertNotified('Zahlung zugeordnet');
        $this->assertSame('0.00', $this->eingaenge->offenerBetrag($forderung));
        $this->assertSame('festgeschrieben', DB::table('buchung')->where('id', $buchung)->value('status'));
    }
}

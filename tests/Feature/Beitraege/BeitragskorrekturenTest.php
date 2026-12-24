<?php

declare(strict_types=1);

namespace Tests\Feature\Beitraege;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragskorrekturen;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Mitgliedskonto;
use App\Beitraege\Zahlungseingaenge;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\BeitraegeUndLastschrift\Beitragsklaerungsliste;
use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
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
use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Mitgliedsnummer;
use App\Partner\Partnerverwaltung;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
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

/**
 * Rückwirkende Änderungen am Beitrag: Klärungsfälle mit Nachforderung, Erstattung oder Verzicht (Fachkonzept 7.6)
 *
 * @phpstan-import-type Fall from Beitragskorrekturen
 */
final class BeitragskorrekturenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private Zahlungseingaenge $eingaenge;

    private int $art;

    private int $mitgliedsart;

    private int $kasse;

    private int $girokonto;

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
        if ($saetze->festlegen($antrag->id, $this->art, $this->mitgliedsart, '2025-01-01', '10.22', null, 'Beitragsordnung (Test)') === Beitragssaetze::BEANTRAGT) {
            $saetze->umsetzen($umsetzung->id, (int) DB::table('beitragssatz_aenderung')->where('status', 'beantragt')->value('id'));
        }
        $this->kasse = $this->konto('Kasse')->id;
        $this->girokonto = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2020-01-01', 'Vereinskonto (Test)', 'DE02120300000000202051', 'BYLADEM1001');
        app(Geschaeftsjahre::class)->anlegen(2026);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{partner: int, mitgliedschaft: int, nummer: string} Mitglied, das überweist, mit Forderung über 24 € */
    private function mitglied(string $nachname, ?string $iban = null, string $zahlweise = 'ueberweisung', string $ab = '2026-01-01'): array
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Erika', 'nachname' => $nachname]);
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($partner, $ab, $this->mitgliedsart);
        $mandat = null;
        if ($iban !== null) {
            $konto = app(Bankverbindungen::class)->anlegen($partner, $ab, 'Erika '.$nachname, $iban);
            if ($zahlweise === 'lastschrift') {
                $mandat = app(Mandate::class)->erteilen($partner, $konto, $ab, 'Beitrittserklärung (Test)');
            }
        }
        app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $this->art, $ab, array_filter([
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

    /** @param  array{jahresbetrag?: string, befreiungsgrund?: string}  $zustand */
    private function aendern(int $mitgliedschaft, array $zustand, string $ab = '2026-01-01'): void
    {
        $id = (int) DB::table('beitragsvereinbarung')->where('mitgliedschaft_id', $mitgliedschaft)->value('id');
        app(Beitragsvereinbarungen::class)->aendern($id, $ab, $zustand, kommentar: 'Rückwirkend nachgetragen (Test)');
    }

    /** @return Fall|null */
    private function fallOderNichts(int $mitgliedschaft): ?array
    {
        foreach (app(Beitragskorrekturen::class)->faelle() as $f) {
            if ($f['mitgliedschaft_id'] === $mitgliedschaft) {
                return $f;
            }
        }

        return null;
    }

    /** @return Fall */
    private function fall(int $mitgliedschaft): array
    {
        return $this->fallOderNichts($mitgliedschaft) ?? self::fail("Kein Klärungsfall für Mitgliedschaft {$mitgliedschaft}");
    }

    #[Test]
    public function nachforderung_erstattung_und_verzicht(): void
    {
        $korrekturen = app(Beitragskorrekturen::class);
        $anna = $this->mitglied('Anna');
        $bert = $this->mitglied('Bert');
        $clara = $this->mitglied('Clara');
        $lauf = app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $this->assertSame([], $korrekturen->faelle(), 'Direkt nach dem Lauf passt alles');

        // Clara hat schon überwiesen
        $umsatz = $this->eingang('24.00', ['gegenpartei_name' => 'Clara', 'verwendungszweck' => 'Beitrag '.$clara['nummer']]);
        $this->eingaenge->zuordnen($this->kasse, $umsatz, $this->forderung($clara['mitgliedschaft']), '24.00');

        // Ist schon Geld geflossen, wird nicht der ganze Lauf storniert
        try {
            app(Beitragslauf::class)->stornieren($this->kasse, $lauf, 'falscher Betrag (Test)');
            $this->fail('Storno trotz Zahlung');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('schon (teilweise) bezahlt', $e->getMessage());
        }

        // Rückwirkend: Anna und Clara befreit, Bert zahlt mehr
        $this->aendern($anna['mitgliedschaft'], ['befreiungsgrund' => 'Härtefall (Test)']);
        $this->aendern($clara['mitgliedschaft'], ['befreiungsgrund' => 'Härtefall (Test)']);
        $this->aendern($bert['mitgliedschaft'], ['jahresbetrag' => '36.00']);

        $faelle = $korrekturen->faelle();
        $this->assertCount(3, $faelle);
        $this->assertSame(['0.00', '24.00', '-24.00'], [$this->fall($anna['mitgliedschaft'])['soll'], $this->fall($anna['mitgliedschaft'])['ist'], $this->fall($anna['mitgliedschaft'])['differenz']]);
        $this->assertSame('12.00', $this->fall($bert['mitgliedschaft'])['differenz']);
        $this->assertStringContainsString('Härtefall', (string) $this->fall($anna['mitgliedschaft'])['hinweis']);

        // Grund ist Pflicht, Richtung muss passen, ein veralteter Unterschied bucht nichts
        foreach ([
            ['erstattung', '  ', '-24.00', 'Begründung'],
            ['nachforderung', 'Test', '-24.00', 'Erstattung oder Verzicht'],
            ['erstattung', 'Test', '-12.00', 'inzwischen geändert'],
        ] as [$entscheidung, $grund, $differenz, $meldung]) {
            try {
                $korrekturen->entscheiden($this->kasse, $anna['mitgliedschaft'], $this->art, 2026, $entscheidung, $grund, $differenz);
                $this->fail($meldung);
            } catch (\DomainException $e) {
                $this->assertStringContainsString($meldung, $e->getMessage());
            }
        }

        // Anna: Erstattung als Gutschrift auf die offene Forderung
        $korrekturen->entscheiden($this->kasse, $anna['mitgliedschaft'], $this->art, 2026, 'erstattung', 'rückwirkend befreit (Test)', '-24.00');
        $this->assertSame('24.00', DB::table('gutschrift')->where('forderung_id', $this->forderung($anna['mitgliedschaft']))->value('betrag'));
        $this->assertSame('0.00', app(Mitgliedskonto::class)->fuerPartner($anna['partner'], '2026-12-10')['saldo']);
        $this->assertNull($this->fallOderNichts($anna['mitgliedschaft']));

        // Bert: Nachforderung als neue Forderung, die alte bleibt
        $korrekturen->entscheiden($this->kasse, $bert['mitgliedschaft'], $this->art, 2026, 'nachforderung', 'Erhöhung nachgetragen (Test)', '12.00');
        $neu = DB::table('forderung')->where('mitgliedschaft_id', $bert['mitgliedschaft'])->where('entstehungsgrund', 'korrektur')->first();
        $this->assertNotNull($neu);
        $this->assertSame(['12.00', '2026-12-10', 'ueberweisung'], [$neu->betrag, $neu->faellig_am, $neu->zahlweise]);
        $this->assertSame((int) $neu->id, (int) DB::table('beitragskorrektur')->where('entscheidung', 'nachforderung')->value('forderung_id'));
        $this->assertSame('36.00', app(Mitgliedskonto::class)->fuerPartner($bert['partner'], '2026-12-10')['saldo']);
        $this->assertNull($this->fallOderNichts($bert['mitgliedschaft']));

        // Clara: bezahlt, also keine Gutschrift; die Datenbank lässt sie auch am Dienst vorbei nicht zu
        try {
            $korrekturen->entscheiden($this->kasse, $clara['mitgliedschaft'], $this->art, 2026, 'erstattung', 'befreit (Test)', '-24.00');
            $this->fail('Erstattung von Bezahltem');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Offen sind nur noch 0.00', $e->getMessage());
        }
        try {
            DB::transaction(fn () => DB::table('gutschrift')->insert([
                'forderung_id' => $this->forderung($clara['mitgliedschaft']), 'betrag' => '0.01', 'grund' => 'Test', 'erstellt_von' => $this->kasse,
            ]));
            $this->fail('Gutschrift über den offenen Betrag hinaus');
        } catch (QueryException $e) {
            $this->assertStringContainsString('nur noch 0.00 € offen', $e->getMessage());
        }
        $korrekturen->entscheiden($this->kasse, $clara['mitgliedschaft'], $this->art, 2026, 'verzicht', 'Beitrag für 2026 bleibt (Test)', '-24.00');
        $this->assertNull($this->fallOderNichts($clara['mitgliedschaft']));
        $this->assertSame([], $korrekturen->faelle());

        // Ändert sich der Beitrag danach noch einmal, zählt nur der neue Unterschied
        $this->aendern($bert['mitgliedschaft'], ['jahresbetrag' => '30.00']);
        $this->assertSame('-6.00', $this->fall($bert['mitgliedschaft'])['differenz']);

        // Unveränderlich und protokolliert
        $this->assertSame('Korrektur', DB::table('aenderungsprotokoll')->where('tabelle', 'beitragskorrektur')->value('aenderungsart'));
        try {
            DB::transaction(fn () => DB::table('beitragskorrektur')->update(['grund' => 'anders']));
            $this->fail('Korrektur geändert');
        } catch (QueryException) {
            $this->addToAssertionCount(1);
        }
    }

    #[Test]
    public function klaerungsfaelle_in_der_oberflaeche(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $dora = $this->mitglied('Dora');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $this->aendern($dora['mitgliedschaft'], ['jahresbetrag' => '30.00']);
        $this->anmelden(Rolle::Kasse);

        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(1, $liste['Beitrag rückwirkend geändert']['anzahl']);

        Livewire::test(Beitragsklaerungsliste::class)
            ->assertSee('Erika Dora')
            ->assertSee('+6,00')
            ->callAction(TestAction::make('entscheiden')->table($this->art.'-2026-'.$dora['mitgliedschaft']),
                ['entscheidung' => 'nachforderung', 'grund' => 'Erhöhung nachgetragen (Test)'])
            ->assertNotified('Nachforderung vermerkt');
        $this->assertSame(1, DB::table('forderung')->where('entstehungsgrund', 'korrektur')->count());
    }

    /** Abgeschlossene Geschäftsjahre prüft Fundus nicht mehr von selbst; der Filter in der Liste zeigt sie (22.12.2026) */
    #[Test]
    public function abgeschlossene_jahre_nur_ueber_den_filter(): void
    {
        Filament::setCurrentPanel('verwaltung');
        // Das Vorjahr: Vor seinem Ende lässt sich ein Geschäftsjahr nicht prüfen oder abschließen
        app(Geschaeftsjahre::class)->anlegen(2025);
        $dora = $this->mitglied('Dora', ab: '2025-01-01');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2025, null);
        $this->aendern($dora['mitgliedschaft'], ['jahresbetrag' => '30.00'], '2025-01-01');
        $korrekturen = app(Beitragskorrekturen::class);

        Kontext::vorgang(Aenderungsart::Korrektur, Quelle::Verwaltung, 'Jahr schließen (Test)', kommentar: 'Test');
        // Während der Prüfung lässt sich noch korrigieren, also bleibt der Fall sichtbar
        DB::table('geschaeftsjahr')->where('bezeichnung', '2025')->update(['status' => 'in Prüfung']);
        $this->assertSame(1, $korrekturen->anzahl());

        // Der Trigger prüft den Abschluss selbst (Jahresabschluss); hier zählt nur der Status
        DB::table('geschaeftsjahr')->where('bezeichnung', '2025')->update(['status' => 'abgeschlossen']);
        $this->assertSame(0, $korrekturen->anzahl());
        $this->assertSame([], $korrekturen->faelle());
        $this->assertCount(1, $korrekturen->faelle(auchAbgeschlossene: true));

        $this->anmelden(Rolle::Kasse);
        Livewire::test(Beitragsklaerungsliste::class)
            ->assertDontSee('Erika Dora')
            ->filterTable('jahre', 'alle')
            ->assertSee('Erika Dora')
            ->callAction(TestAction::make('entscheiden')->table($this->art.'-2025-'.$dora['mitgliedschaft']),
                ['entscheidung' => 'nachforderung', 'grund' => 'Nachgetragen (Test)'])
            ->assertNotified('Nachforderung vermerkt');
        $this->assertSame([], $korrekturen->faelle(auchAbgeschlossene: true));
    }

    /**
     * Beitrag im Kündigungsablauf klären (5.12.2026, W1): Der Schritt nach „Kündigen“ entscheidet Erstattung oder Verzicht
     * und führt dann zur Kündigungsbestätigung.
     */
    #[Test]
    public function beitrag_klaeren_im_kuendigungsablauf(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $emil = $this->mitglied('Emil');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $this->aendern($emil['mitgliedschaft'], ['befreiungsgrund' => 'Härtefall (Test)']);
        $this->anmelden(Rolle::Vorsitz, Rolle::Kasse);

        Livewire::test(PartnerAnsicht::class, ['partner' => $emil['partner']])
            ->mountAction('beitragKlaeren', ['mitgliedschaft' => $emil['mitgliedschaft'], 'beitragsart' => $this->art, 'jahr' => 2026, 'bestaetigung' => true])
            ->assertMountedActionModalSee('Beitrag 2026 schon erhoben')
            ->assertSchemaStateSet(['entscheidung' => 'erstattung', 'grund' => 'Kündigung'])
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Erstattung vermerkt');
        $this->assertNull($this->fallOderNichts($emil['mitgliedschaft']), 'Der Fall ist entschieden');
    }
}

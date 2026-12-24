<?php

declare(strict_types=1);

namespace Tests\Feature\Beitraege;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragseingaenge;
use App\Beitraege\Beitragslauf;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\Zahlungseingaenge;
use App\Filament\Seiten\Kassenbuch\Kontoumsatzliste;
use App\Kassenbuch\Buchungskategorien;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Kassenbuch\Kontoumsaetze;
use App\Kassenbuch\Richtung;
use App\Kassenbuch\Sphaere;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Mitglieder\Mitgliedsnummer;
use App\Models\Kontoumsatz;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Beitragseingang gleich beim Buchen zuordnen und „Als Beitrag buchen“ für mehrere Eingänge (28.11.2026,
 * Fachkonzept 7.5, 10.7).
 */
final class BeitragBuchenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $art;

    private int $kategorie;

    private int $mitgliedsart;

    private int $kasse;

    private int $giro;

    private \Closure $repeaterZurueck;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        Filament::setCurrentPanel('verwaltung');
        $this->repeaterZurueck = Repeater::fake();
        $this->kategorie = app(Buchungskategorien::class)->mitSphaere('2020-01-01', 'Beiträge (Test)', Richtung::Einnahme, Sphaere::Ideell);
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag', 'regelmaessig', $this->kategorie);
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Testmitglied', true, true);
        foreach (['beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich'], 'beitrag.faelligkeit_monate' => 11] as $schluessel => $wert) {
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
        $this->giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2020-01-01', 'Vereinskonto (Test)');
        app(Geschaeftsjahre::class)->anlegen(2026);
    }

    protected function tearDown(): void
    {
        ($this->repeaterZurueck)();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @return array{mitgliedschaft: int, nummer: string} Mitglied, für das der Beitragslauf eine Forderung über 24 € stellt */
    private function mitglied(string $nachname): array
    {
        $partner = app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Erika', 'nachname' => $nachname]);
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2026-01-01', $this->mitgliedsart);
        app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $this->art, '2026-01-01',
            ['jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'ueberweisung']);

        return [
            'mitgliedschaft' => $mitgliedschaft,
            'nummer' => app(Mitgliedsnummer::class)->anzeigen((int) DB::table('mitgliedschaft')->where('id', $mitgliedschaft)->value('mitgliedsnummer')),
        ];
    }

    private function forderung(int $mitgliedschaft): int
    {
        return (int) DB::table('forderung')->where('mitgliedschaft_id', $mitgliedschaft)->value('id');
    }

    private function eingang(string $betrag, string $name, string $zweck): Kontoumsatz
    {
        return Kontoumsatz::liste()->findOrFail(app(Kontoumsaetze::class)->erfassen($this->giro, '2026-12-07', $betrag,
            ['gegenpartei_name' => $name, 'verwendungszweck' => $zweck]));
    }

    #[Test]
    public function buchen_ordnet_den_eindeutigen_beitrag_gleich_zu_und_belegt_die_kategorie_vor(): void
    {
        $sommer = $this->mitglied('Sommer');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $forderung = $this->forderung($sommer['mitgliedschaft']);
        $umsatz = $this->eingang('24.00', 'Erika Sommer', 'Beitrag '.$sommer['nummer']);
        $this->anmelden(Rolle::Kasse);

        $test = Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($umsatz))
            ->assertSchemaStateSet(['beitrag_zuordnen' => true, 'beitrag_forderung' => $forderung, 'vorschlag' => $this->kategorie])
            ->assertMountedActionModalSee('Beitrag gleich zuordnen');
        $test->callMountedAction()->assertHasNoFormErrors()->assertNotified('Gebucht und Beitrag zugeordnet');

        $this->assertSame(1, DB::table('buchung_kontoumsatz_gueltig')->where('kontoumsatz_id', $umsatz->id)->count());
        $this->assertSame((string) $this->kategorie, (string) DB::table('buchung_zeile')->value('buchungskategorie_id'));
        $this->assertSame('0.00', app(Zahlungseingaenge::class)->offenerBetrag($forderung));
    }

    #[Test]
    public function abgewaehlt_wird_nur_gebucht_und_ohne_eindeutigen_vorschlag_fehlt_das_feld(): void
    {
        $sommer = $this->mitglied('Sommer');
        $this->mitglied('Winter');
        $this->mitglied('Winter');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $this->anmelden(Rolle::Kasse);

        $umsatz = $this->eingang('24.00', 'Erika Sommer', 'Beitrag '.$sommer['nummer']);
        Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($umsatz))
            ->fillForm(['beitrag_zuordnen' => false])
            ->callMountedAction()->assertHasNoFormErrors()->assertNotified('Gebucht');
        $this->assertSame(0, DB::table('zahlung')->count());

        // Zwei Mitglieder mit gleichem Namen: gleich viele Punkte, also kein Vorschlag
        $zweideutig = $this->eingang('24.00', 'Familie Winter', 'Beitrag');
        $this->assertNull(app(Beitragseingaenge::class)->vorschlag($zweideutig->id));
        Livewire::test(Kontoumsatzliste::class)
            ->mountAction(TestAction::make('buchen')->table($zweideutig))
            ->assertMountedActionModalDontSee('Beitrag gleich zuordnen');
    }

    #[Test]
    public function scheitert_die_zuordnung_gibt_es_auch_keine_buchung(): void
    {
        $sommer = $this->mitglied('Sommer');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $forderung = $this->forderung($sommer['mitgliedschaft']);
        $erster = $this->eingang('24.00', 'Erika Sommer', 'Beitrag '.$sommer['nummer']);
        $zweiter = $this->eingang('24.00', 'Erika Sommer', 'Beitrag '.$sommer['nummer']);
        $this->anmelden(Rolle::Kasse);

        // Der erste Dialog ist offen, inzwischen bezahlt ein anderer Eingang die Forderung
        $test = Livewire::test(Kontoumsatzliste::class)->mountAction(TestAction::make('buchen')->table($erster))
            ->assertSchemaStateSet(['beitrag_forderung' => $forderung]);
        Livewire::test(Kontoumsatzliste::class)->mountAction(TestAction::make('buchen')->table($zweiter))->callMountedAction();
        $this->assertSame('0.00', app(Zahlungseingaenge::class)->offenerBetrag($forderung));

        $test->callMountedAction()->assertNotified('Nicht möglich');
        $this->assertSame(0, DB::table('buchung_kontoumsatz_gueltig')->where('kontoumsatz_id', $erster->id)->count());
    }

    #[Test]
    public function als_beitrag_buchen_bucht_die_eindeutigen_und_meldet_den_rest(): void
    {
        $sommer = $this->mitglied('Sommer');
        $herbst = $this->mitglied('Herbst');
        app(Beitragslauf::class)->ausfuehren($this->kasse, $this->art, 2026, null);
        $passt = $this->eingang('24.00', 'Erika Sommer', 'Beitrag '.$sommer['nummer']);
        $zuViel = $this->eingang('30.00', 'Erika Herbst', 'Beitrag '.$herbst['nummer']);
        $fremd = $this->eingang('50.00', 'Unbekannt', 'Spende');
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Kontoumsatzliste::class)
            ->callTableBulkAction('alsBeitrag', [$passt, $zuViel, $fremd])
            ->assertNotified('1 Eingang gebucht und zugeordnet');

        $this->assertSame([$passt->id], DB::table('buchung_kontoumsatz_gueltig')->pluck('kontoumsatz_id')->map(intval(...))->all());
        $this->assertSame('0.00', app(Zahlungseingaenge::class)->offenerBetrag($this->forderung($sommer['mitgliedschaft'])));
        $ergebnis = app(Beitragseingaenge::class)->alleBuchen($this->kasse, [$passt->id, $zuViel->id, $fremd->id]);
        $this->assertSame([], $ergebnis['gebucht']);
        $this->assertSame([$passt->id => 'schon gebucht', $zuViel->id => 'mehr als offen (24,00 €), bitte einzeln buchen',
            $fremd->id => 'kein eindeutiger Vorschlag'], $ergebnis['uebersprungen']);
    }
}

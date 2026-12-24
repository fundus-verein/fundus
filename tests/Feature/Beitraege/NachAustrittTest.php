<?php

declare(strict_types=1);

namespace Tests\Feature\Beitraege;

use App\Beitraege\Beitragsarten;
use App\Beitraege\Beitragssaetze;
use App\Beitraege\Beitragsvereinbarungen;
use App\Beitraege\NachAustritt;
use App\Filament\Arbeitslisten;
use App\Filament\Seiten\Mitglieder\NachAustrittliste;
use App\Lastschrift\Bankverbindungen;
use App\Lastschrift\Mandate;
use App\Mitglieder\Mitgliederverwaltung;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Prüfliste umgekehrt: nach dem Austritt läuft Vereinbarung oder Mandat weiter (Fachkonzept 7.4) */
final class NachAustrittTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private NachAustritt $pruefung;

    private int $art;

    private int $mitgliedsart;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->pruefung = app(NachAustritt::class);
        $this->art = app(Beitragsarten::class)->anlegen('2020-01-01', 'Testbeitrag');
        $this->mitgliedsart = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Testmitglied', true, true);
        foreach (['beitrag.modell' => 'frei', 'beitrag.rhythmen' => ['jaehrlich']] as $schluessel => $wert) {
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
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function partner(string $nachname): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => 'Kim', 'nachname' => $nachname]);
    }

    private function mandat(int $partner, string $iban = 'DE89370400440532013000'): int
    {
        $konto = app(Bankverbindungen::class)->anlegen($partner, '2026-01-01', 'Kim Zahler', $iban);

        return app(Mandate::class)->erteilen($partner, $konto, '2026-01-01', 'Beitrittserklärung (Test)');
    }

    /** @return array{mitgliedschaft: int, vereinbarung: int} */
    private function mitglied(int $partner, int $mandat): array
    {
        $mitgliedschaft = app(Mitgliederverwaltung::class)->aufnehmen($partner, '2026-01-01', $this->mitgliedsart);
        $vereinbarung = app(Beitragsvereinbarungen::class)->vereinbaren($mitgliedschaft, $this->art, '2026-01-01', [
            'jahresbetrag' => '24.00', 'rhythmus' => 'jaehrlich', 'zahlweise' => 'lastschrift', 'sepa_mandat_id' => $mandat,
        ]);

        return ['mitgliedschaft' => $mitgliedschaft, 'vereinbarung' => $vereinbarung];
    }

    #[Test]
    public function jedes_kind_hat_sein_mandat_und_nach_dem_austritt_laeuft_nur_das_eigene_weiter(): void
    {
        // Zahlen die Eltern, steht „Kim Zahler“ nur als Kontoinhaber an der Bankverbindung; Konto und Mandat gehören dem Kind (8.2)
        $eins = $this->partner('Eins');
        $zwei = $this->partner('Zwei');
        $mandat1 = $this->mandat($eins);
        $mandat2 = $this->mandat($zwei);
        $kind1 = $this->mitglied($eins, $mandat1);
        $this->mitglied($zwei, $mandat2);
        $this->assertCount(0, $this->pruefung->faelle());

        // Kind 1 tritt aus: seine Vereinbarung und sein Mandat laufen weiter, Kind 2 ist nicht betroffen
        app(Mitgliederverwaltung::class)->verstorben($kind1['mitgliedschaft'], '2026-10-31', kommentar: 'Rückwirkend nachgetragen (Test)');
        $faelle = $this->pruefung->faelle();
        $this->assertSame([['vereinbarung', $kind1['vereinbarung'], '2026-11-01', 'Kim Eins'], ['mandat', $mandat1, '2026-11-01', 'Kim Eins']],
            array_map(fn (array $f): array => [$f['art'], $f['id'], $f['beendet_ab'], $f['name']], $faelle));
        $this->assertStringContainsString('läuft unbefristet weiter', $faelle[0]['text']);

        $this->pruefung->vereinbarungBeenden($kind1['vereinbarung']);
        $this->assertSame(['mandat'], array_column($this->pruefung->faelle(), 'art'));
        $this->assertSame('2026-11-01', DB::table('beitragsvereinbarung_zustand')->where('beitragsvereinbarung_id', $kind1['vereinbarung'])->max(DB::raw('upper(gueltig)::text')));

        $this->pruefung->mandatWiderrufen($mandat1, 'Mitgliedschaft beendet (Test)');
        $this->assertCount(0, $this->pruefung->faelle());
        $this->assertSame('widerrufen', DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $mandat1)->whereRaw("gueltig @> '2027-01-01'::date")->value('status'));
        $this->assertSame('aktiv', DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $mandat1)->whereRaw("gueltig @> '2026-10-31'::date")->value('status'));
        $this->assertSame('aktiv', DB::table('sepa_mandat_zustand')->where('sepa_mandat_id', $mandat2)->whereRaw("gueltig @> '2027-01-01'::date")->value('status'));

        $this->expectExceptionMessage('noch gebraucht oder ist nicht mehr aktiv');
        $this->pruefung->mandatWiderrufen($mandat1, 'noch einmal');
    }

    #[Test]
    public function seite_und_arbeitsliste(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $partner = $this->partner('Seite');
        $mandat = $this->mandat($partner);
        $m = $this->mitglied($partner, $mandat);
        app(Mitgliederverwaltung::class)->verstorben($m['mitgliedschaft'], '2026-10-31', kommentar: 'Rückwirkend nachgetragen (Test)');
        $user = $this->mitZweitemFaktor($this->konto('Verwaltung'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung);
        $this->aktiveRolle($user, Rolle::Kasse);
        $this->actingAs($user);

        $liste = array_column(Arbeitslisten::fuer((int) auth()->id()), null, 'titel');
        $this->assertSame(2, $liste['Nach Austritt noch aktiv']['anzahl']);

        // Für Markierte (8.12.2026): die Zeile der anderen Art wird übersprungen
        $beide = ['vereinbarung-'.$m['vereinbarung'], 'mandat-'.$mandat];
        Livewire::test(NachAustrittliste::class)
            ->assertSee('Kim Seite')
            ->assertSee('Beitragsvereinbarung „Testbeitrag“ läuft unbefristet weiter')
            ->selectTableRecords($beide)
            ->callAction(TestAction::make('alleBeenden')->table()->bulk())
            ->assertNotified('1 Vereinbarung beendet')
            ->assertDontSee('läuft unbefristet weiter')
            ->assertSee('ist weiter aktiv')
            ->selectTableRecords(['mandat-'.$mandat])
            ->callAction(TestAction::make('alleWiderrufen')->table()->bulk(), ['grund' => 'Austritt (Test)'])
            ->assertNotified('1 Mandat widerrufen')
            ->assertSee('Nach Austritten läuft nichts mehr weiter');

        // Ohne „Mitglied ändern“ bleibt Beenden ausgegraut (Mitgliederverwaltung, nicht Kasse)
        $zweite = $this->partner('Zweite');
        $m2 = $this->mitglied($zweite, $this->mandat($zweite, 'DE12500105170648489890'));
        app(Mitgliederverwaltung::class)->verstorben($m2['mitgliedschaft'], '2026-10-31', kommentar: 'Rückwirkend nachgetragen (Test)');
        $kasse = $this->mitZweitemFaktor($this->konto('Kasse2'));
        $this->aktiveRolle($kasse, Rolle::Kasse);
        $this->actingAs($kasse);
        Livewire::test(NachAustrittliste::class)
            ->assertActionDisabled(TestAction::make('beenden')->table('vereinbarung-'.$m2['vereinbarung']));
    }
}

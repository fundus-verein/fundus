<?php

declare(strict_types=1);

namespace Tests\Feature\Haushalt;

use App\Antraege\Foerderrichtlinie;
use App\Filament\Seiten\Berichte\Haushaltsplanseite;
use App\Haushalt\Haushaltsplaene;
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
use App\Models\User;
use App\Projekte\Projektart;
use App\Projekte\Projekte;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Vorstand\Beschluesse;
use App\Vorstand\Gremien;
use App\Vorstand\Gremienart;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Haushaltsplan mit Versionen, Beschluss und Plan-Ist-Vergleich (Fachkonzept 10.12, I25). Daten erfunden. */
final class HaushaltsplanTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private User $kasse;

    private User $vorsitz;

    private int $jahr;

    private int $foerderung;

    private int $beitrag;

    private int $fest;

    private Haushaltsplaene $plaene;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-05-04 10:00');
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen('haushalt.aktiv', '2020-01-01', true, grundlage: 'Test', kommentar: 'Test', heute: '2020-01-01');
        });
        $this->kasse = $this->mitZweitemFaktor($this->konto('Kasse'));
        $this->aktiveRolle($this->kasse, Rolle::Kasse, '2020-01-01');
        $this->vorsitz = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($this->vorsitz, Rolle::Vorsitz, '2020-01-01');
        $this->actingAs($this->kasse);

        $vorjahr = app(Geschaeftsjahre::class)->anlegen(2025);
        $this->jahr = app(Geschaeftsjahre::class)->anlegen(2026);
        $kategorien = app(Buchungskategorien::class);
        $this->beitrag = $kategorien->mitSphaere('2020-01-01', 'Testbeitrag', Richtung::Einnahme, Sphaere::Ideell);
        $this->foerderung = $kategorien->mitSphaere('2020-01-01', 'Testförderung', Richtung::Ausgabe, Sphaere::Ideell);
        $this->fest = app(Projekte::class)->anlegen('Sommerfest', Projektart::Veranstaltung, '2025-01-01');
        $konto = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2020-01-01', 'Testgiro');
        foreach ([['2025-03-01', '50.00', $this->beitrag, null], ['2025-04-01', '-30.00', $this->foerderung, null], ['2026-03-01', '120.00', $this->beitrag, null], ['2026-04-01', '-80.00', $this->foerderung, null], ['2026-04-02', '-15.00', $this->foerderung, $this->fest]] as [$tag, $betrag, $kategorie, $projekt]) {
            $umsatz = app(Kontoumsaetze::class)->erfassen($konto, $tag, $betrag);
            app(Buchungen::class)->erfassen(Buchungsart::EinnahmeAusgabe, $tag, 'Test', [$umsatz], [new Buchungszeile($betrag, $kategorie, Sphaere::Ideell, projekt: $projekt)]);
        }
        $this->plaene = app(Haushaltsplaene::class);
        $this->assertGreaterThan(0, $vorjahr);
    }

    private function beschluss(): int
    {
        $gremium = app(Gremien::class)->anlegen(Gremienart::Vorstand, '2020-01-01', 'Testvorstand', 'TV');

        return app(Beschluesse::class)->erfassen($gremium, '2026-01-15', 'sitzung', 'Haushalt', 'Der Haushalt ist beschlossen.');
    }

    /** @return array<string, array<string, mixed>> */
    private function zeilen(?int $plan): array
    {
        return array_column($this->plaene->vergleich($this->jahr, $plan), null, 'bezeichnung');
    }

    #[Test]
    public function der_entwurf_schlaegt_das_vorjahr_vor_und_der_vergleich_geht_auf(): void
    {
        $plan = $this->plaene->entwurf($this->jahr);
        $z = $this->zeilen($plan);
        $this->assertSame(5000, $z['Testbeitrag']['plan_einnahmen']);
        $this->assertSame(3000, $z['Testförderung']['plan_ausgaben']);
        $this->assertSame(9500, $z['Testförderung']['ist_ausgaben']);
        $this->assertTrue($z['Testförderung']['ueberschritten']);

        // Der genauere Ansatz bekommt seine Zeile, die Summe bleibt
        $this->plaene->ansatz($plan, null, null, $this->fest, '0', '20.00', false, null);
        $z = $this->zeilen($plan);
        $this->assertSame(8000, $z['Testförderung']['ist_ausgaben']);
        $this->assertSame(9500, array_sum(array_column($z, 'ist_ausgaben')));
        $this->plaene->ansatzLoeschen((int) $z['Testbeitrag']['id']);
        $this->assertSame(12000, $this->zeilen($plan)['Testbeitrag (ohne Ansatz)']['ist_einnahmen']);
        $this->expectExceptionMessage('schon einen Entwurf');
        $this->plaene->entwurf($this->jahr);
    }

    #[Test]
    public function nach_dem_beschluss_ist_der_plan_fest_und_ein_nachtrag_ersetzt_ihn(): void
    {
        $plan = $this->plaene->entwurf($this->jahr);
        $this->plaene->ansatz($plan, (int) $this->zeilen($plan)['Testförderung']['id'], $this->foerderung, null, '0', '100.00', true, null);
        try {
            $this->plaene->beschliessen($plan, $this->beschluss());
            $this->fail('Die Kasse beschließt nicht');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Recht', $e->getMessage());
        }
        $this->actingAs($this->vorsitz);
        $this->plaene->beschliessen($plan, (int) DB::table('beschluss')->value('id'));
        $this->assertSame('100.00', $this->plaene->foerdervolumen('2026-06-01'));
        $this->assertSame('100.00', app(Foerderrichtlinie::class)->volumen('2026-06-01'));

        $this->actingAs($this->kasse);
        $nachtrag = $this->plaene->entwurf($this->jahr);
        $this->assertTrue($this->zeilen($nachtrag)['Testförderung']['foerdervolumen']);
        $this->actingAs($this->vorsitz);
        $this->plaene->beschliessen($nachtrag, (int) DB::table('beschluss')->value('id'));
        $this->assertSame('ersetzt', DB::table('haushaltsplan')->where('id', $plan)->value('status'));
        $this->assertSame($nachtrag, $this->plaene->geltend($this->jahr));
        $this->expectException(QueryException::class);
        DB::table('haushaltsplan_ansatz')->where('haushaltsplan_id', $nachtrag)->update(['ausgaben' => '5.00']);
    }

    #[Test]
    public function die_seite_zeigt_den_vergleich_und_nur_mit_schalter(): void
    {
        $plan = $this->plaene->entwurf($this->jahr);
        Livewire::test(Haushaltsplanseite::class)->assertOk()->assertSee('Testförderung')->assertSee('Version 1, Entwurf')
            ->callAction(TestAction::make('verwerfen')->table(), data: ['grund' => 'Versehen']);
        $this->assertSame('verworfen', DB::table('haushaltsplan')->where('id', $plan)->value('status'));
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen('haushalt.aktiv', '2026-01-01', false, grundlage: 'Test', kommentar: 'Test', heute: '2026-01-01');
        });
        $this->assertFalse(Haushaltsplanseite::canAccess());
    }
}

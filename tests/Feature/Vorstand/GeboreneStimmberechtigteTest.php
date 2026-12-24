<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Filament\Seiten\Vorstand\Stimmberechtigtenliste;
use App\Mitglieder\Mitgliedsarten;
use App\Partner\Partnerverwaltung;
use App\Vorstand\GeboreneStimmberechtigte;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Geborene Stimmberechtigte der MV ohne Mitgliedschaft (Satzung § 12 Abs. 2, Fachkonzept 14.1, I71) */
final class GeboreneStimmberechtigteTest extends TestCase
{
    use DatabaseTransactions;
    use MitMitgliedern;
    use MitRollen;

    private GeboreneStimmberechtigte $dienst;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dienst = app(GeboreneStimmberechtigte::class);
    }

    private function nichtMitglied(string $vorname): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => $vorname, 'nachname' => 'Schule']);
    }

    #[Test]
    public function schulleitung_und_stellvertretung_stimmen_ohne_mitgliedschaft(): void
    {
        $leitung = $this->nichtMitglied('Lena');
        $stv = $this->nichtMitglied('Lars');
        $this->dienst->besetzen('Schulleitung', $leitung, '2024-08-01', 'Satzung § 12 Abs. 2');
        $this->dienst->besetzen('Stellvertretende Schulleitung', $stv, '2024-08-01');

        $namen = array_column($this->dienst->stimmberechtigte('2026-05-01'), 'name');
        $this->assertSame(['Lars Schule', 'Lena Schule'], $namen);
        $this->assertSame([], $this->dienst->stimmberechtigte('2024-07-31'), 'vor dem Beginn gilt noch nichts');
    }

    #[Test]
    public function wer_mitglied_und_geborener_ist_hat_nur_eine_stimme(): void
    {
        $art = app(Mitgliedsarten::class)->anlegen('2020-01-01', 'Test ordentlich', stimmberechtigt: true, beitragspflichtig: true);
        $partner = $this->mitgliedAnlegen('Mara', 'Doppelt');
        $this->dienst->besetzen('Schulleitung', $partner, '2024-08-01');

        $liste = array_values(array_filter($this->dienst->stimmberechtigte('2026-05-01'), fn (array $p): bool => $p['partner_id'] === $partner));
        $this->assertCount(1, $liste, 'I71: eine Person, eine eigene Stimme');
        $this->assertSame(['Mitglied', 'Schulleitung'], $liste[0]['gruende']);
        $this->assertGreaterThan(0, $art);
    }

    #[Test]
    public function nachfolge_beendet_die_vorgaengerin_am_beginn(): void
    {
        $alt = $this->nichtMitglied('Alt');
        $neu = $this->nichtMitglied('Neu');
        $this->dienst->besetzen('Schulleitung', $alt, '2020-08-01');
        $this->dienst->besetzen('Schulleitung', $neu, '2026-08-01');

        $this->assertSame('Alt Schule', $this->dienst->am('2026-07-31')[0]->name);
        $this->assertSame('Neu Schule', $this->dienst->am('2026-08-01')[0]->name);
        $this->assertCount(1, $this->dienst->am('2026-08-01'));
    }

    #[Test]
    public function beenden_und_fehlerfaelle(): void
    {
        $leitung = $this->nichtMitglied('Lena');
        $id = $this->dienst->besetzen('Schulleitung', $leitung, '2024-08-01');

        $this->dienst->beenden($id, '2026-02-01', 'Rückwirkend nachgetragen (Test)');
        $this->assertSame([], $this->dienst->am('2026-02-01'));
        $this->assertCount(1, $this->dienst->am('2026-01-31'));

        try {
            $this->dienst->beenden($id, '2024-08-01');
            $this->fail('Ende vor Beginn muss scheitern');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('nach dem Beginn', $e->getMessage());
        }
        $this->expectException(\DomainException::class);
        $this->dienst->besetzen('  ', $leitung, '2026-03-01');
    }

    #[Test]
    public function die_datenbank_verhindert_zwei_personen_in_einer_funktion(): void
    {
        $a = $this->nichtMitglied('Anna');
        $b = $this->nichtMitglied('Berta');
        $this->dienst->besetzen('Schulleitung', $a, '2024-08-01');

        $this->expectException(QueryException::class);
        DB::insert("insert into versammlung_geborene_stimmberechtigte (funktion, partner_id, gueltig) values ('Schulleitung', ?, daterange('2025-01-01', null))", [$b]);
    }

    #[Test]
    public function oberflaeche_eintragen_und_beenden(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Schriftfuehrung, '2020-01-01');
        $this->actingAs($user);
        $leitung = $this->nichtMitglied('Lena');

        Livewire::test(Stimmberechtigtenliste::class)
            ->callAction(TestAction::make('besetzen')->table(), ['funktion' => 'Schulleitung', 'partner_id' => $leitung, 'ab' => '2024-08-01', 'bezug' => 'Satzung § 12 Abs. 2'])
            ->assertHasNoActionErrors()
            ->assertSee('Lena Schule')->assertSee('Schulleitung');

        $id = (int) DB::table('versammlung_geborene_stimmberechtigte')->value('id');
        Livewire::test(Stimmberechtigtenliste::class)
            ->callAction(TestAction::make('beenden')->table((string) $id), ['ab' => now()->toDateString()])
            ->assertHasNoActionErrors();
        $this->assertSame([], $this->dienst->am(now()->addDay()->toDateString()));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Gruppen;

use App\Filament\Seiten\Mitglieder\Gruppenliste;
use App\Filament\Seiten\Mitglieder\Gruppenmitglieder;
use App\Gruppen\Gruppen;
use App\Models\Gruppenzugehoerigkeit;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Mitglieder › Gruppen und die Mitglieder einer Gruppe zum Stichtag. Alle Daten sind erfunden.
 */
final class GruppenOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    private function person(string $vorname): int
    {
        return app(Partnerverwaltung::class)->personAnlegen('2020-01-01', ['vorname' => $vorname, 'nachname' => 'Beispiel']);
    }

    #[Test]
    public function mitgliederverwaltung_legt_gruppe_an_und_nimmt_auf(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        Livewire::test(Gruppenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), ['bezeichnung' => 'Helferpool', 'ab' => '2025-01-01', 'zweck' => 'Schulfest'])
            ->assertHasNoFormErrors()
            ->assertNotified('Angelegt');
        $id = (int) DB::table('gruppe_zustand')->where('bezeichnung', 'Helferpool')->value('gruppe_id');

        $anna = $this->person('Anna');
        $ben = $this->person('Ben');
        Livewire::test(Gruppenmitglieder::class, ['gruppe' => $id])
            ->assertSee('Helferpool')
            ->callAction(TestAction::make('aufnehmen')->table(), ['partner' => [$anna, $ben], 'ab' => '2025-03-01', 'rolle' => 'Kuchen'])
            ->assertHasNoFormErrors()
            ->assertNotified('2 aufgenommen');

        $ben = Gruppenzugehoerigkeit::zurGruppe($id, now()->toDateString())->where('partner_id', $ben)->firstOrFail();
        Livewire::test(Gruppenmitglieder::class, ['gruppe' => $id])
            ->callAction(TestAction::make('austragen')->table($ben), ['ab' => now()->subDay()->toDateString()])  // letzter Tag dabei
            ->assertNotified('Ausgetragen');

        $this->assertSame(1, Gruppenzugehoerigkeit::zurGruppe($id, now()->toDateString())->count());
        // Früherer Stichtag: Ben war dabei
        Livewire::test(Gruppenmitglieder::class, ['gruppe' => $id, 'stichtag' => '2025-06-01'])
            ->assertSee('Ben Beispiel')->assertSee('Anna Beispiel');
    }

    /** Rolle ändern vor einer schon eingetragenen späteren Rolle: der Dialog fragt, statt abzubrechen (8.12.2026) */
    #[Test]
    public function rolle_aendern_fragt_nach_spaeterer_rolle(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);
        $id = app(Gruppen::class)->anlegen('Helferpool', '2025-01-01');
        $anna = $this->person('Anna');
        DB::transaction(function () use ($id, $anna): void {
            app(Gruppen::class)->aufnehmen($id, [$anna], '2025-03-01', 'Kuchen');
            app(Gruppen::class)->rolleAendern($id, $anna, now()->addMonth()->toDateString(), 'Kasse');
        });
        $zeile = Gruppenzugehoerigkeit::zurGruppe($id, now()->toDateString())->where('partner_id', $anna)->firstOrFail();
        $heute = now()->toDateString();

        Livewire::test(Gruppenmitglieder::class, ['gruppe' => $id])
            ->callAction(TestAction::make('rolle')->table($zeile), ['ab' => $heute, 'rolle' => 'Grill'])
            ->assertHasFormErrors(['folge' => 'required']);
        Livewire::test(Gruppenmitglieder::class, ['gruppe' => $id])
            ->callAction(TestAction::make('rolle')->table($zeile), ['ab' => $heute, 'rolle' => 'Grill', 'folge' => 'erhalten'])
            ->assertHasNoFormErrors();

        $rollen = DB::table('gruppe_partner')->where(['gruppe_id' => $id, 'partner_id' => $anna])->orderByRaw('lower(gueltig)')->pluck('rolle')->all();
        $this->assertSame(['Kuchen', 'Grill', 'Kasse'], $rollen);
    }

    #[Test]
    public function rechte_sehen_definieren_pflegen(): void
    {
        $this->anmelden(Rolle::Kasse);
        $id = app(Gruppen::class)->anlegen('Sponsoren', '2025-01-01');

        $this->anmelden(Rolle::Schriftfuehrung);
        Livewire::test(Gruppenliste::class)->assertActionDisabled(TestAction::make('anlegen')->table());
        Livewire::test(Gruppenmitglieder::class, ['gruppe' => $id])->assertActionEnabled(TestAction::make('aufnehmen')->table());

        $this->anmelden(Rolle::Vorstand);
        Livewire::test(Gruppenmitglieder::class, ['gruppe' => $id])->assertActionDisabled(TestAction::make('aufnehmen')->table());

        $this->anmelden(Rolle::Datenschutz);
        $this->get(Gruppenliste::getUrl())->assertForbidden();
    }
}

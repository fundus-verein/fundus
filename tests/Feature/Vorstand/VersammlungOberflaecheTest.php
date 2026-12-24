<?php

declare(strict_types=1);

namespace Tests\Feature\Vorstand;

use App\Filament\Seiten\Vorstand\Versammlungsakte;
use App\Filament\Seiten\Vorstand\Versammlungsliste;
use App\Vorstand\Versammlungen;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Oberfläche der Mitgliederversammlung: Liste, Tagesordnung, Akte mit Teilnehmerliste (Fachkonzept 14.1). Daten erfunden. */
final class VersammlungOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $this->travelTo('2026-05-04 10:00');
    }

    private function anmelden(Rolle $rolle): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, $rolle, '2020-01-01');
        $this->actingAs($user);
    }

    #[Test]
    public function eine_versammlung_anlegen_und_die_tagesordnung_festlegen(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);

        Livewire::test(Versammlungsliste::class)
            ->callAction(TestAction::make('neu')->table(), [
                'art' => 'ordentlich', 'datum' => '2026-06-30', 'beginn' => '19:00', 'ort' => 'Aula der Schule', 'form' => 'praesenz', 'stichtag' => '2026-06-01',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('Aula der Schule');

        $id = (int) DB::table('versammlung')->value('id');
        Livewire::test(Versammlungsliste::class)
            ->callAction(TestAction::make('tagesordnung')->table((string) $id), [
                'punkte' => [['titel' => 'Begrüßung', 'beschreibung' => null], ['titel' => 'Kassenbericht', 'beschreibung' => 'durch die Kasse']],
            ])
            ->assertHasNoActionErrors();

        $this->assertSame(['Begrüßung', 'Kassenbericht'], array_map(fn ($t): string => $t->titel, app(Versammlungen::class)->tagesordnung($id)));
    }

    #[Test]
    public function ohne_das_recht_sind_die_aktionen_gesperrt(): void
    {
        $this->anmelden(Rolle::Kasse);

        Livewire::test(Versammlungsliste::class)->assertSuccessful()->assertActionDisabled(TestAction::make('neu')->table());
    }

    #[Test]
    public function die_akte_zeigt_die_tagesordnung_und_noch_keine_liste(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);
        $mv = app(Versammlungen::class);
        $id = $mv->anlegen('ordentlich', '2026-06-30', '19:00', 'Aula der Schule', 'praesenz', null, '2026-06-01');
        $mv->topHinzufuegen($id, 'Begrüßung');

        Livewire::test(Versammlungsakte::class, ['versammlung' => $id])
            ->assertSuccessful()
            ->assertSee('Begrüßung')
            ->assertSee('Noch keine Teilnehmerliste');
    }

    #[Test]
    public function eine_unbekannte_versammlung_gibt_404(): void
    {
        $this->anmelden(Rolle::Schriftfuehrung);

        $this->get(Versammlungsakte::getUrl(['versammlung' => 999999]))->assertNotFound();
    }
}

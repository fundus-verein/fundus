<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Filament\Seiten\Mitglieder\Partnerliste;
use App\Models\Partner;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Knöpfe ohne Recht: sichtbar, ausgegraut, mit Hinweis, und trotzdem nicht ausführbar (App\Filament\Rechtehinweis) */
final class RechtehinweisTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    #[Test]
    public function ohne_recht_ist_der_knopf_sichtbar_aber_ausgegraut_mit_hinweis(): void
    {
        $this->anmelden(Rolle::Vorstand);

        Livewire::test(Partnerliste::class)
            ->assertActionVisible(TestAction::make('personAnlegen')->table())
            ->assertActionDisabled(TestAction::make('personAnlegen')->table())
            ->assertSee('Dafür fehlt dir das Recht „Mitglied anlegen und ändern“.', false);
    }

    #[Test]
    public function ein_ausgegrauter_knopf_tut_auch_per_handgebauter_anfrage_nichts(): void
    {
        $this->anmelden(Rolle::Vorstand);
        $vorher = Partner::query()->count();

        Livewire::test(Partnerliste::class)
            ->callAction(TestAction::make('personAnlegen')->table(), ['ab' => '2026-01-01', 'vorname' => 'Unbefugt', 'nachname' => 'Angelegt']);

        $this->assertSame($vorher, Partner::query()->count());
    }

    #[Test]
    public function mit_recht_ist_der_knopf_frei_und_ohne_hinweis(): void
    {
        $this->anmelden(Rolle::Mitgliederverwaltung);

        Livewire::test(Partnerliste::class)
            ->assertActionEnabled(TestAction::make('personAnlegen')->table())
            ->assertDontSee('Dafür fehlt dir das Recht', false);
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Mitglieder;

use App\Filament\Seiten\Mitglieder\PartnerAnsicht;
use App\Partner\Merkmalsgruppe;
use App\Partner\Partnerverwaltung;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** „Ändern ab …“: Die Frage nach späteren Einträgen kommt nur, wenn es einen gibt, und nennt ihn konkret. */
final class FolgefrageTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private int $partner;

    protected function setUp(): void
    {
        parent::setUp();
        // Feste Uhr: Die Termine unten liegen 2030 und brauchen sonst irgendwann eine Begründung (über 30 Tage zurück, 3.8)
        $this->travelTo('2027-01-15 10:00');
        Filament::setCurrentPanel('verwaltung');
        $verwaltung = app(Partnerverwaltung::class);
        $this->partner = DB::transaction(function () use ($verwaltung): int {
            $id = $verwaltung->personAnlegen('2020-01-01', ['vorname' => 'Ida', 'nachname' => 'Folgetest']);
            // Schon erfasst: Namensänderung ab 01.03.2030
            $verwaltung->fortschreiben(Merkmalsgruppe::Personenname, $id, '2030-03-01', ['vorname' => 'Ida', 'nachname' => 'Späterfeld']);

            return $id;
        });

        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Mitgliederverwaltung);
        $this->actingAs($user);
    }

    private function aendern(): TestAction
    {
        return TestAction::make('aendern')->arguments(['gruppe' => Merkmalsgruppe::Personenname->value, 'schluessel' => $this->partner]);
    }

    #[Test]
    public function mit_spaeterem_eintrag_fragt_der_dialog_konkret(): void
    {
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->mountAction($this->aendern())
            ->fillForm(['ab' => '2028-01-01'], 'mountedActionSchema0')
            ->assertFormFieldExists('folge', 'mountedActionSchema0', fn (Radio $feld): bool => $feld->isVisible()
                && is_string($label = $feld->getLabel())
                && str_starts_with($label, 'Ab 01.03.2030 ist schon „')
                && str_contains($label, 'Späterfeld')
                && ($feld->getOptions()['erhalten'] ?? '') === 'Behalten: meine Änderung gilt nur bis 28.02.2030, danach wieder der spätere Eintrag');
    }

    #[Test]
    public function ohne_spaeteren_eintrag_bleibt_die_frage_weg(): void
    {
        Livewire::test(PartnerAnsicht::class, ['partner' => $this->partner])
            ->mountAction($this->aendern())
            ->fillForm(['ab' => '2031-01-01', 'vorname' => 'Ida', 'nachname' => 'Ganzneu'], 'mountedActionSchema0')
            ->assertFormFieldHidden('folge', 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors();
    }
}

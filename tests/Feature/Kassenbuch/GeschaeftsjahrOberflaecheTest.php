<?php

declare(strict_types=1);

namespace Tests\Feature\Kassenbuch;

use App\Filament\Seiten\Kassenbuch\Geschaeftsjahrliste;
use App\Kassenbuch\Geldkonten;
use App\Kassenbuch\Geschaeftsjahre;
use App\Kassenbuch\Kontoart;
use App\Models\Geschaeftsjahr;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Kassenbuch › Geschäftsjahre: anlegen und Eröffnungssalden erfassen (Fachkonzept 10.8) */
final class GeschaeftsjahrOberflaecheTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
    }

    private function anmelden(Rolle $rolle, ?string $bezug = null): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, $rolle, bezug: $bezug);
        $this->actingAs($user);
    }

    #[Test]
    public function kasse_legt_das_naechste_geschaeftsjahr_an(): void
    {
        $this->anmelden(Rolle::Kasse);
        app(Geschaeftsjahre::class)->anlegen(2027);

        Livewire::test(Geschaeftsjahrliste::class)
            // Vorschlag im Formular: das Jahr nach dem letzten angelegten
            ->mountAction(TestAction::make('anlegen')->table())
            ->assertSchemaStateSet(['jahr' => 2028], 'mountedActionSchema0')
            ->callMountedAction()
            ->assertHasNoActionErrors()
            ->assertNotified('Geschäftsjahr angelegt');

        $this->assertSame(['2027', '2028'], DB::table('geschaeftsjahr')->orderBy('zeitraum')->pluck('bezeichnung')->all());
        $this->assertTrue(DB::table('belegnummernkreis')->join('geschaeftsjahr as j', 'j.id', '=', 'geschaeftsjahr_id')->where('j.bezeichnung', '2028')->exists());

        // Dasselbe Jahr noch einmal: die Datenbank lehnt ab, die Oberfläche meldet es
        Livewire::test(Geschaeftsjahrliste::class)
            ->callAction(TestAction::make('anlegen')->table(), ['jahr' => 2028])
            ->assertNotified('Nicht möglich');
    }

    #[Test]
    public function eroeffnungssaldo_nur_im_ersten_jahr(): void
    {
        $this->anmelden(Rolle::Kasse);
        $erstes = app(Geschaeftsjahre::class)->anlegen(2027);
        $zweites = app(Geschaeftsjahre::class)->anlegen(2028);
        $giro = app(Geldkonten::class)->anlegen(Kontoart::Girokonto, '2027-01-01', 'Testgiro');

        Livewire::test(Geschaeftsjahrliste::class)
            ->assertActionHidden(TestAction::make('eroeffnungssaldo')->table(Geschaeftsjahr::liste()->findOrFail($zweites)))
            ->callAction(TestAction::make('eroeffnungssaldo')->table(Geschaeftsjahr::liste()->findOrFail($erstes)), [
                'geldkonto_id' => $giro, 'betrag' => '59.483,78', 'nachweis' => 'Kontoauszug 12/2026',
            ])
            ->assertHasNoActionErrors()
            ->assertNotified('Eröffnungssaldo erfasst');

        $this->assertSame('59483.78', DB::table('eroeffnungssaldo')->where('geschaeftsjahr_id', $erstes)->value('betrag'));
    }

    #[Test]
    public function kassenpruefung_sieht_kann_aber_nichts_anlegen(): void
    {
        $this->anmelden(Rolle::Kassenpruefung, '[2027-01-01,2028-01-01)');

        Livewire::test(Geschaeftsjahrliste::class)
            ->assertActionDisabled(TestAction::make('anlegen')->table());
    }
}

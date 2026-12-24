<?php

declare(strict_types=1);

namespace Tests\Feature\Beitraege;

use App\Beitraege\Mahnstufen;
use App\Filament\Seiten\BeitraegeUndLastschrift\Mahnstufenliste;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Mahnstufen als Regelliste mit „gilt ab“ pflegen (Fachkonzept 7.7, 5.12) */
final class MahnstufenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-15');
        Filament::setCurrentPanel('verwaltung');
    }

    private function als(Rolle $rolle): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson '.$rolle->value));
        $this->aktiveRolle($user, $rolle, '2020-01-01');
        $this->actingAs($user);
    }

    #[Test]
    public function vorgaben_stehen_in_reihenfolge_und_eine_neue_stufe_bekommt_einen_eindeutigen_schluessel(): void
    {
        $stufen = app(Mahnstufen::class);
        $this->assertSame(['Zahlungserinnerung', '1. Mahnung'], array_map(fn (\stdClass $s): string => $s->bezeichnung, $stufen->liste('2026-03-15')));

        $stufen->anlegen('2026-04-01', '2. Mahnung', 3, 21, 'Beschluss (Test)');
        $this->assertCount(2, $stufen->liste('2026-03-31'), 'neue Stufe erst ab ihrem Datum');
        $this->assertSame([14, 14, 21], array_map(fn (\stdClass $s): int => (int) $s->abstand_tage, $stufen->liste('2026-04-01')));
        $this->assertSame('2_mahnung', DB::table('mahnstufe')->orderByDesc('id')->value('schluessel'));

        $stufen->anlegen('2026-05-01', '2. Mahnung', 4, 30, 'Beschluss (Test)');
        $this->assertSame('2_mahnung_2', DB::table('mahnstufe')->orderByDesc('id')->value('schluessel'), 'gleicher Name, neuer Schlüssel');
    }

    #[Test]
    public function nummer_gibt_es_je_tag_nur_einmal(): void
    {
        $this->expectException(\Throwable::class);
        app(Mahnstufen::class)->anlegen('2026-04-01', 'Doppelt', 1, 7, 'Beschluss (Test)');
    }

    #[Test]
    public function mahnstufen_in_der_oberflaeche_pflegen(): void
    {
        $this->als(Rolle::Vorsitz);

        Livewire::test(Mahnstufenliste::class)
            ->assertSee('Zahlungserinnerung')->assertSee('14 Tage')
            ->callAction(TestAction::make('anlegen')->table(), data: [
                'ab' => '2026-03-15', 'bezeichnung' => '2. Mahnung', 'reihenfolge' => 3, 'abstand_tage' => 21,
            ])
            ->assertHasActionErrors(['kommentar' => 'required']);

        Livewire::test(Mahnstufenliste::class)
            ->callAction(TestAction::make('anlegen')->table(), data: [
                'ab' => '2026-03-15', 'bezeichnung' => '2. Mahnung', 'reihenfolge' => 3, 'abstand_tage' => 21, 'kommentar' => 'Beschluss V-2026-010',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('2. Mahnung')->assertSee('21 Tage');

        $id = (int) DB::table('mahnstufe')->where('schluessel', 'erinnerung')->value('id');
        Livewire::test(Mahnstufenliste::class)
            ->callAction(TestAction::make('aendern')->table((string) $id), data: [
                'ab' => '2026-03-15', 'bezeichnung' => 'Zahlungserinnerung', 'reihenfolge' => 1, 'abstand_tage' => 10, 'kommentar' => 'Beschluss V-2026-011',
            ])
            ->assertHasNoActionErrors()
            ->assertSee('10 Tage');
        $this->assertSame(10, (int) app(Mahnstufen::class)->liste('2026-03-15')[0]->abstand_tage);
        $this->assertSame(14, (int) app(Mahnstufen::class)->liste('2026-03-14')[0]->abstand_tage, 'bis gestern galt der alte Abstand');
    }

    #[Test]
    public function kasse_sieht_mahnstufen_aendert_sie_aber_nicht(): void
    {
        $this->als(Rolle::Kasse);

        Livewire::test(Mahnstufenliste::class)
            ->assertSee('1. Mahnung')
            ->assertActionDisabled(TestAction::make('anlegen')->table());
    }
}

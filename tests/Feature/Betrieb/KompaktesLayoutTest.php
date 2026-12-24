<?php

declare(strict_types=1);

namespace Tests\Feature\Betrieb;

use App\Zugang\Rolle;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Kompaktes Layout für kleine Bildschirme (resources/views/filament/teile/kompakt.blade.php) */
final class KompaktesLayoutTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    #[Test]
    public function jede_seite_bekommt_die_dichteren_abstaende(): void
    {
        $user = $this->mitZweitemFaktor($this->konto('Testperson'));
        $this->aktiveRolle($user, Rolle::Vorstand);

        $this->actingAs($user)->get('/verwaltung')->assertOk()
            ->assertSee('--spacing: 0.2rem', false)
            ->assertSee('.fi-tabs:not(.fi-contained) { margin-inline: 0;', false)
            ->assertSee('.fi-page-sub-navigation-tabs { order: -1; }', false);
    }
}

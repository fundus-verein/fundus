<?php

declare(strict_types=1);

namespace Tests\Feature\Zugang;

use App\Filament\Seiten\Start;
use App\Filament\Seiten\Vertraulichkeit as Seite;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use App\Zugang\Vertraulichkeit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Verpflichtung auf Vertraulichkeit vor dem ersten Blick auf Daten (Fachkonzept 17.7). Daten erfunden. */
final class VertraulichkeitTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    private function text(string $ab, string $text): void
    {
        DB::transaction(function () use ($ab, $text): void {
            Kontext::vorgang(Aenderungsart::Fortschreibung, Quelle::Verwaltung, 'Test', 'Test');
            app(Vereinsparameter::class)->festlegen(Vertraulichkeit::PARAMETER, $ab, $text, grundlage: 'Test', kommentar: 'Test', heute: $ab);
        });
    }

    #[Test]
    public function ohne_text_fragt_fundus_nicht_mit_text_erst_bestaetigen_dann_daten(): void
    {
        $this->travelTo('2026-05-04 10:00');
        $konto = $this->mitZweitemFaktor($this->konto('Vertraulich'));
        $this->aktiveRolle($konto, Rolle::Mitgliederverwaltung, '2020-01-01');
        $this->actingAs($konto);
        $this->get(Start::getUrl())->assertOk();

        $this->text('2026-05-01', 'Ich halte **alle** Daten vertraulich.');
        $this->get(Start::getUrl())->assertRedirect(Seite::getUrl());
        $this->get(Seite::getUrl())->assertOk()->assertSee('<strong>alle</strong>', false)->assertSee('Fassung vom 01.05.2026');

        Livewire::test(Seite::class)->call('bestaetigen')->assertHasErrors(['gelesen' => 'accepted']);
        Livewire::test(Seite::class)->set('gelesen', true)->call('bestaetigen')->assertRedirect(Start::getUrl());
        $this->get(Start::getUrl())->assertOk();
        $this->assertTrue(DB::table('aenderungsprotokoll')->where('tabelle', 'vertraulichkeitsverpflichtung')->exists());

        // Neue Fassung: noch einmal fragen
        $this->text('2026-05-04', 'Ich halte alle Daten vertraulich, neu.');
        $this->get(Start::getUrl())->assertRedirect(Seite::getUrl());
        $this->assertSame('2026-05-01', app(Vertraulichkeit::class)->zuletzt((int) $konto->id)?->fassung_ab);
    }
}

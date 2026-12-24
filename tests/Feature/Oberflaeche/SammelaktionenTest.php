<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Seiten\BeitraegeUndLastschrift\Guthabenrueckzahlungsliste;
use App\Filament\Seiten\Mitglieder\Jubilaeumsliste;
use App\Filament\Seiten\PostUndDokumente\Briefstapelliste;
use App\Filament\Seiten\Vorstand\Regelwerkparameterliste;
use App\Zugang\Rolle;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * Mehrfachauswahl (8.12.2026): Die Listen, deren Sammelaktionen nicht schon in einem Fachtest laufen, haben sie
 * und zeigen sich. Die Ausführung prüfen die Fachtests der übrigen Listen; der Baustein ist überall derselbe
 * (App\Filament\Tabelle\Sammelaktion).
 */
final class SammelaktionenTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    #[Test]
    public function die_seltenen_listen_haben_ihre_sammelaktionen(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $this->withoutVite();
        $this->anmelden(Rolle::Vorsitz, Rolle::Kasse, Rolle::Schriftfuehrung);

        foreach ([
            Jubilaeumsliste::class => ['nachrichtAnMarkierte', 'wiedervorlageMarkierte'],
            Briefstapelliste::class => ['alleFreigeben', 'alleGedruckt', 'alleZurPost'],
            Guthabenrueckzahlungsliste::class => ['alleFreigeben', 'alleAblehnen'],
            Regelwerkparameterliste::class => ['alleGeprueft'],
        ] as $seite => $aktionen) {
            $test = Livewire::test($seite)->assertOk();
            foreach ($aktionen as $aktion) {
                $test->assertActionExists(TestAction::make($aktion)->table()->bulk());
            }
        }
    }
}

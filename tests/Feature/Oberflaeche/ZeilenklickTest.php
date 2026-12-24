<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Seiten\PostUndDokumente\Briefstapelliste;
use App\Filament\Seiten\PostUndDokumente\Portaldateiliste;
use App\Filament\Seiten\Verwaltung\Benutzer;
use App\Filament\Seiten\Vorstand\Beschlussliste;
use App\Filament\Seiten\Vorstand\Versammlungsliste;
use App\Filament\Tabelle\Zeilenklick;
use App\Zugang\Rolle;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Tables\Table;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/** Klick auf eine Zeile macht dasselbe wie ihr Knopf „Ansehen“ oder „Öffnen“ (Audit 22.12.2026, N15) */
final class ZeilenklickTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('verwaltung');
        $konto = $this->mitZweitemFaktor($this->konto('Zeilenklicktest'));
        $this->aktiveRolle($konto, Rolle::Vorsitz);
        $this->actingAs($konto);
    }

    /** @return array<string, array{class-string, string|null}> */
    public static function listen(): array
    {
        return [
            'Fenster „Ansehen“' => [Beschlussliste::class, 'ansehen'],
            'Briefstapel' => [Briefstapelliste::class, 'ansehen'],
            'Portaldateien' => [Portaldateiliste::class, 'ansehen'],
            'ohne solchen Knopf' => [Benutzer::class, null],
        ];
    }

    /** @param class-string $seite */
    #[Test]
    #[DataProvider('listen')]
    public function zeile_klickt_die_aktion_ansehen(string $seite, ?string $aktion): void
    {
        $tabelle = $this->tabelle($seite);
        if ($aktion !== null) {
            // Hier geht es nur um die Verdrahtung, darum ist der Knopf in jeder Zeile sichtbar und ohne Fenster
            $tabelle->recordActions([Action::make($aktion)]);
            Zeilenklick::einrichten($tabelle);
        }

        $this->assertSame($aktion, $tabelle->getRecordAction(['id' => 1]));
        $this->assertNull($tabelle->getRecordUrl(['id' => 1]));
    }

    #[Test]
    public function zeile_folgt_der_adresse_des_knopfs_oeffnen(): void
    {
        $url = $this->tabelle(Versammlungsliste::class)->getRecordUrl(['id' => 7]);

        $this->assertStringContainsString('versammlung=7', (string) $url);
    }

    #[Test]
    public function ausgeblendete_und_ausgegraute_knoepfe_klickt_auch_die_zeile_nicht(): void
    {
        foreach ([Action::make('ansehen')->hidden(), Action::make('ansehen')->disabled()] as $aktion) {
            $tabelle = $this->tabelle(Benutzer::class)->recordActions([$aktion]);
            Zeilenklick::einrichten($tabelle);

            $this->assertNull($tabelle->getRecordAction(['id' => 1]));
        }
    }

    #[Test]
    public function kacheln_werden_kein_knopf(): void
    {
        $tabelle = $this->tabelle(Benutzer::class)->contentGrid(['md' => 2])->recordActions([Action::make('ansehen')]);
        Zeilenklick::einrichten($tabelle);

        $this->assertNull($tabelle->getRecordAction(['id' => 1]));
    }

    /** @param class-string $seite */
    private function tabelle(string $seite): Table
    {
        $liste = Livewire::test($seite)->instance();
        $this->assertTrue(method_exists($liste, 'getTable'));

        return $liste->getTable();
    }
}

<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Aenderungsmarkierung;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Geänderte Felder in Dialogen: jedes Feld nennt dem Browser seinen Livewire-Pfad */
final class AenderungsmarkierungTest extends TestCase
{
    #[Test]
    public function jede_feldart_bekommt_ihren_pfad(): void
    {
        $felder = [TextInput::make('vorname'), Select::make('anrede'), DatePicker::make('ab'), Toggle::make('aktiv')];
        Schema::make()->statePath('mountedActions.0.data')->components($felder)->getComponents(withHidden: true);

        foreach ($felder as $feld) {
            $this->assertSame(
                'mountedActions.0.data.'.$feld->getName(),
                $feld->getExtraFieldWrapperAttributes()[Aenderungsmarkierung::ATTRIBUT] ?? null,
                $feld::class,
            );
        }
    }

    #[Test]
    public function abbrechen_im_dialog_ist_fuer_die_rueckfrage_erkennbar(): void
    {
        // Das Skript fragt vor dem Verwerfen geänderter Felder (30.11.2026); „Abbrechen“ erkennt es an diesem Attribut
        $abbrechen = Action::make('bearbeiten')->getModalCancelAction();
        $this->assertNotNull($abbrechen);
        $this->assertTrue($abbrechen->getExtraAttributes()[Aenderungsmarkierung::SCHLIESSEN] ?? false);

        // Andere Knöpfe nicht, sonst käme die Rückfrage auch beim Speichern
        $this->assertArrayNotHasKey(Aenderungsmarkierung::SCHLIESSEN, Action::make('speichern')->getExtraAttributes());
    }

    #[Test]
    public function das_skript_fragt_vor_dem_verwerfen(): void
    {
        $skript = view('filament.teile.geaendert')->render();
        foreach (['fi-modal-window-ctn', 'fi-modal-close-btn', '[data-fu-schliessen]', 'Escape', 'beforeunload', 'livewire:navigate'] as $ausloeser) {
            $this->assertStringContainsString($ausloeser, $skript, "Rückfrage fehlt für {$ausloeser}");
        }
    }

    #[Test]
    public function eigene_rahmenattribute_mit_merge_behalten_den_pfad(): void
    {
        $feld = TextInput::make('plz')->extraFieldWrapperAttributes(['class' => 'schmal'], merge: true);
        Schema::make()->statePath('data')->components([$feld])->getComponents(withHidden: true);

        $attribute = $feld->getExtraFieldWrapperAttributes();
        $this->assertSame('data.plz', $attribute[Aenderungsmarkierung::ATTRIBUT] ?? null);
        $this->assertSame('schmal', $attribute['class'] ?? null);
    }

    #[Test]
    public function keine_maske_ueberschreibt_die_rahmenattribute(): void
    {
        // Ohne merge: true ginge das Pfad-Attribut verloren und das Feld würde nie markiert
        $treffer = [];
        $dateien = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app')));
        foreach ($dateien as $datei) {
            if (! $datei->isFile() || $datei->getExtension() !== 'php') {
                continue;
            }
            $inhalt = (string) file_get_contents($datei->getPathname());
            $suche = '->extraFieldWrapperAttributes(';
            for ($stelle = strpos($inhalt, $suche); $stelle !== false; $stelle = strpos($inhalt, $suche, $stelle + 1)) {
                // Aufruf bis zur passenden schließenden Klammer
                $tiefe = 0;
                $ende = $stelle + strlen($suche) - 1;
                for ($i = $ende; $i < strlen($inhalt); $i++) {
                    $tiefe += match ($inhalt[$i]) {
                        '(' => 1, ')' => -1, default => 0
                    };
                    if ($tiefe === 0) {
                        $ende = $i;
                        break;
                    }
                }
                if (! str_contains(substr($inhalt, $stelle, $ende - $stelle), 'merge: true')) {
                    $treffer[] = $datei->getPathname();
                }
            }
        }

        $this->assertSame([], $treffer);
    }
}

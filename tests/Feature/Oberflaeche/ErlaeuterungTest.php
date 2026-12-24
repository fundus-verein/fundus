<?php

declare(strict_types=1);

namespace Tests\Feature\Oberflaeche;

use App\Filament\Erlaeuterung;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** Erläuterungen erscheinen als i-Symbol mit Tooltip, nicht als grauer Text unter dem Feld */
final class ErlaeuterungTest extends TestCase
{
    #[Test]
    public function feld_bekommt_symbol_und_tooltip_statt_hilfetext(): void
    {
        $feld = TextInput::make('ab')->erlaeuterung('Erster Tag, an dem das gilt.');

        $this->assertSame(Erlaeuterung::SYMBOL, $feld->getHintIcon());
        $this->assertSame('Erster Tag, an dem das gilt.', $feld->getHintIconTooltip());
    }

    #[Test]
    public function keine_maske_nutzt_noch_den_grauen_hilfetext(): void
    {
        // Damit es einheitlich bleibt: neue Hilfetexte bitte mit ->erlaeuterung()
        $treffer = [];
        $dateien = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('app/Filament')));
        foreach ($dateien as $datei) {
            if ($datei->isFile() && str_contains((string) file_get_contents($datei->getPathname()), '->helperText(')) {
                $treffer[] = $datei->getPathname();
            }
        }

        $this->assertSame([], $treffer);
    }

    #[Test]
    public function ohne_text_kein_symbol(): void
    {
        $this->assertNull(TextInput::make('ab')->erlaeuterung(null)->getHintIcon());
        $this->assertNull(TextInput::make('ab')->erlaeuterung(fn (): string => '')->getHintIcon());
    }

    #[Test]
    public function spalte_bekommt_symbol_und_tooltip(): void
    {
        $spalte = TextColumn::make('bezeichnung')->erlaeuterung('Was der Wert bewirkt');

        $this->assertSame(Erlaeuterung::SYMBOL, $spalte->getIcon(null));
        $this->assertSame('Was der Wert bewirkt', $spalte->getTooltip());
    }
}

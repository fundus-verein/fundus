<?php

declare(strict_types=1);

namespace Tests\Unit\Filament;

use App\Filament\Tabelle\Sammelergebnis;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Die Meldung einer Sammelaktion (8.12.2026): Zahl, Einzahl/Mehrzahl, Gründe zusammengefasst */
final class SammelergebnisTest extends TestCase
{
    #[Test]
    public function titel_und_bericht(): void
    {
        $e = new Sammelergebnis(['Mahnung', 'Mahnungen'], 'freigegeben');
        $this->assertSame('Nichts freigegeben', $e->titel());
        $this->assertNull($e->bericht());
        $e->erledigt();
        $this->assertSame('1 Mahnung freigegeben', $e->titel());
        $e->erledigt(2);
        $this->assertSame('3 Mahnungen freigegeben', $e->titel());

        foreach (['A', 'B', 'C', 'D'] as $name) {
            $e->uebersprungen($name, 'schon erledigt');
        }
        $e->uebersprungen('E', 'keine Adresse');
        $this->assertSame("5 übersprungen:\n• 4 Zeilen: schon erledigt\n• E: keine Adresse", $e->bericht());
    }
}

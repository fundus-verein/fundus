<?php

declare(strict_types=1);

namespace Tests\Unit\Filament;

use App\Filament\Betragsfeld;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Ein Betragsfeld für alle Dialoge: deutsch tippen, „1234.50“ in den Formulardaten */
final class BetragsfeldTest extends TestCase
{
    #[Test]
    public function liest_die_ueblichen_schreibweisen(): void
    {
        foreach ([
            '1.234,50' => '1234.50', '1234,5' => '1234.50', '24' => '24.00', '12.50' => '12.50',
            '-22,13' => '-22.13', '529,00 €' => '529.00', '1.234' => '1234.00',
        ] as $eingabe => $erwartet) {
            $this->assertSame($erwartet, Betragsfeld::lesen($eingabe), (string) $eingabe);
        }
        $this->assertSame('150.00', Betragsfeld::lesen(150));
        $this->assertNull(Betragsfeld::lesen(''));
        $this->assertNull(Betragsfeld::lesen('zwölf'));
        $this->assertNull(Betragsfeld::lesen('1,234,5'));
    }
}

<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Farbkontrast;
use App\Vereinsparameter\Werttyp;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/** Kontrast nach WCAG 2.1 (1.4.3) und die Leitplanke „kontrast“ der Akzentfarbe (Fachkonzept 19). */
final class FarbkontrastTest extends TestCase
{
    #[Test]
    public function verhaeltnis_wie_in_der_wcag(): void
    {
        $this->assertEqualsWithDelta(21.0, Farbkontrast::verhaeltnis('#000000'), 0.01);
        $this->assertEqualsWithDelta(1.0, Farbkontrast::verhaeltnis('#FFFFFF'), 0.01);
        // Bekannte Werte: Grau #767676 ist der hellste Grauton mit 4,5 : 1 auf Weiß
        $this->assertEqualsWithDelta(4.54, Farbkontrast::verhaeltnis('#767676'), 0.01);
        $this->assertEqualsWithDelta(4.54, Farbkontrast::verhaeltnis('#ffffff', '#767676'), 0.01, 'Reihenfolge egal');
    }

    #[Test]
    public function zu_helle_akzentfarbe_lehnt_die_leitplanke_ab(): void
    {
        $leitplanken = ['max_laenge' => 7, 'muster' => '^#[0-9A-Fa-f]{6}$', 'pruefung' => 'kontrast'];
        $this->assertNull(Werttyp::Text->pruefe('#1f5f8b', $leitplanken), 'Das Beispiel aus der Erklärung ist lesbar');
        $this->assertNull(Werttyp::Text->pruefe('#767676', $leitplanken));
        $fehler = Werttyp::Text->pruefe('#ffcc00', $leitplanken);
        $this->assertNotNull($fehler);
        $this->assertStringContainsString('4,5 : 1', $fehler);
        $this->assertSame('Text hat nicht das erwartete Format', Werttyp::Text->pruefe('gelb', $leitplanken), 'Erst das Muster, dann der Kontrast');
    }
}

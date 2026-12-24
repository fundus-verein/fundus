<?php

declare(strict_types=1);

namespace Tests\Feature\Formulare;

use App\Formulare\Absendernetz;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Die Drossel der öffentlichen Formulare zählt IPv6-Absender je /64-Netz (Fachkonzept 15.4, Fuzzing 30.11.2026, F13).
 * Vorher reichten wenige Anschlüsse mit wechselnden IPv6-Adressen, um die Grenze aller unbestätigten Eingänge zu füllen.
 */
final class AbsendernetzTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function ipv6_zaehlt_je_netz_ipv4_je_adresse(): void
    {
        $this->assertSame('2001:db8:1:2::/64', Absendernetz::schluessel('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        $this->assertSame('2001:db8:1:2::/64', Absendernetz::schluessel('2001:0db8:0001:0002::1'));
        $this->assertSame('192.0.2.7', Absendernetz::schluessel('192.0.2.7'));
        $this->assertSame('192.0.2.7', Absendernetz::schluessel('::ffff:192.0.2.7'));
        $this->assertSame('', Absendernetz::schluessel(null));
    }

    #[Test]
    public function wechselnde_adressen_aus_einem_netz_teilen_sich_die_grenze(): void
    {
        // Das Formular ist im Test zu (404); die Drossel zählt trotzdem, weil sie vorher greift
        foreach (range(1, 5) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "2001:db8:5:6::{$i}"])->post('/formulare/kontakt')->assertNotFound();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:5:6::99'])->post('/formulare/kontakt')->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8:5:7::1'])->post('/formulare/kontakt')->assertNotFound();
    }
}

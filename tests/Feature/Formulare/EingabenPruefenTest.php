<?php

declare(strict_types=1);

namespace Tests\Feature\Formulare;

use App\Http\Middleware\EingabenPruefen;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * NUL-Bytes und ungültiges UTF-8 enden mit 400, nicht mit einem Serverfehler (Fuzzing 30.11.2026, F1). Vorher führte
 * `vorname=a%00b` im Kontaktformular zu „unsupported Unicode escape sequence“ in jsonb und `%FF` zu einer JsonException.
 */
final class EingabenPruefenTest extends TestCase
{
    use DatabaseTransactions;

    #[Test]
    public function nul_byte_im_formular_gibt_400(): void
    {
        $this->post('/formulare/kontakt', ['vorname' => "a\0b"])->assertStatus(400);
        $this->post('/formulare/mitgliedsantrag', ['geburtsdatum' => "1980-01\0-01"])->assertStatus(400);
    }

    #[Test]
    public function ungueltiges_utf8_gibt_400(): void
    {
        $this->post('/formulare/kontakt', ['vorname' => "M\xFCller"])->assertStatus(400);
        $this->get('/formulare/kontakt?suche=%FF')->assertStatus(400);
    }

    #[Test]
    public function auch_schluessel_und_verschachtelte_werte_zaehlen(): void
    {
        $this->post('/formulare/kontakt', ['angaben' => ['x' => ['y' => "a\0b"]]])->assertStatus(400);
        $this->post('/formulare/kontakt', ["a\0b" => 'x'])->assertStatus(400);
        $this->postJson('/portal/anmelden', ['email' => "a\0b@example.org"])->assertStatus(400);
    }

    #[Test]
    public function gewoehnliche_eingaben_gehen_durch(): void
    {
        // Das Formular ist im Test nicht eingeschaltet: 404 heißt, die Anfrage kam an der Prüfung vorbei
        $this->post('/formulare/kontakt', ['vorname' => 'Jürgen Ünal-Øster 😀'])->assertStatus(404);
        $this->assertTrue(EingabenPruefen::sauber(['a' => ['b' => 'ä', 'c' => 1, 'd' => null]]));
        $this->assertFalse(EingabenPruefen::sauber(['a' => ["x\0"]]));
        $this->assertFalse(EingabenPruefen::sauber("\xC3"));
    }
}

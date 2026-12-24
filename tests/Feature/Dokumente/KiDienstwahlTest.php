<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Erkennung\Feldantwort;
use App\Dokumente\Erkennung\GewaehlterTexterkenner;
use App\Dokumente\Erkennung\GewaehltesSprachmodell;
use App\Dokumente\Erkennung\KiDienstwahl;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Dokumente\Erkennung\Texterkenner;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Ein Schalter für alles: Steht „KI-Dienst für Dokumente“ auf Mistral, liest Mistral Seiten und Felder, auch ohne
 * lokales Modell (23.11.2026, Entscheidung „immer Mistral, wenn OCR Mistral“). Kein echter Aufruf: Http::fake.
 */
final class KiDienstwahlTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-02 10:00');
        config(['services.ki.url' => null, 'services.mistral.schluessel' => 'test-schluessel']);
    }

    private function mistralEinstellen(): void
    {
        app(Vereinsparameter::class)->festlegen('dokumente.ki_ocr_dienst', '2027-01-01', KiDienstwahl::MISTRAL, heute: '2027-01-01');
        app(Vereinsparameter::class)->festlegen('dokumente.ki_eingang', '2027-01-01', true, heute: '2027-01-01');
    }

    #[Test]
    public function ohne_einstellung_bleibt_alles_lokal(): void
    {
        $this->assertInstanceOf(GewaehltesSprachmodell::class, app(Sprachmodell::class));
        $this->assertInstanceOf(GewaehlterTexterkenner::class, app(Texterkenner::class));
        $this->assertFalse(app(KiDienstwahl::class)->mistral());
        // Ohne KI_URL und ohne Mistral gibt es kein Sprachmodell
        $this->assertFalse(app(Sprachmodell::class)->eingerichtet());
        $this->assertSame('ollama:qwen3:4b', app(Sprachmodell::class)->verfahren());
    }

    #[Test]
    public function mistral_braucht_schluessel_und_eine_eingeschaltete_ki(): void
    {
        app(Vereinsparameter::class)->festlegen('dokumente.ki_ocr_dienst', '2027-01-01', KiDienstwahl::MISTRAL, heute: '2027-01-01');
        $this->assertFalse(app(KiDienstwahl::class)->mistral(), 'ohne eingeschaltete KI liest auch die Regel-Erkennung lokal');

        app(Vereinsparameter::class)->festlegen('dokumente.ki_eingang', '2027-01-01', true, heute: '2027-01-01');
        $this->assertTrue(app(KiDienstwahl::class)->mistral());

        config(['services.mistral.schluessel' => '']);
        $this->assertFalse(app(KiDienstwahl::class)->mistral(), 'ohne Schlüssel nie hinaus (E-41)');
    }

    #[Test]
    public function mit_mistral_liest_mistral_die_felder_ohne_lokales_modell(): void
    {
        $this->mistralEinstellen();
        Http::fake(['api.mistral.ai/v1/chat/completions' => Http::response([
            'choices' => [['message' => ['content' => json_encode(['betrag' => ['wert' => '12,50', 'sicherheit' => 88]])]]],
        ])]);
        $schema = Feldantwort::schema(['betrag' => ['type' => 'string']]);

        $modell = app(Sprachmodell::class);
        $this->assertTrue($modell->eingerichtet(), 'Mistral reicht, KI_URL ist leer');
        $this->assertSame(['betrag' => ['wert' => '12,50', 'sicherheit' => 88]], $modell->auslesen('Anweisung', 'Text', $schema));
        $this->assertSame('mistral:mistral-medium-latest', $modell->verfahren());

        Http::assertSent(fn (Request $r): bool => $r['response_format']['type'] === 'json_schema'
            && $r['response_format']['json_schema']['strict'] === true && $r['response_format']['json_schema']['schema'] === $schema
            && $r['temperature'] === 0 && $r->hasHeader('Authorization', 'Bearer test-schluessel'));
    }

    #[Test]
    public function faellt_mistral_aus_springt_das_lokale_modell_ein_wenn_es_da_ist(): void
    {
        $this->mistralEinstellen();
        Http::fake([
            'api.mistral.ai/*' => Http::response([], 500),
            'ki:11434/api/chat' => Http::response(['message' => ['content' => '{"betrag": {"wert": "3,00", "sicherheit": 70}}']]),
        ]);

        // Ohne lokales Modell kommt der Fehler an
        try {
            app(Sprachmodell::class)->auslesen('Anweisung', 'Text', []);
            $this->fail('Ohne Rückfall muss der Fehler ankommen');
        } catch (\RuntimeException $e) {
            $this->assertSame('Mistral meldet einen Fehler (HTTP 500).', $e->getMessage());
        }

        config(['services.ki.url' => 'http://ki:11434']);
        $modell = app(Sprachmodell::class);
        $this->assertSame(['betrag' => ['wert' => '3,00', 'sicherheit' => 70]], $modell->auslesen('Anweisung', 'Text', []));
        $this->assertSame('ollama:qwen3:4b', $modell->verfahren());
    }

    #[Test]
    public function die_antwort_wird_flach_und_die_sicherheit_begrenzt(): void
    {
        $roh = ['a' => ['wert' => 'x', 'sicherheit' => 140], 'b' => ['wert' => '', 'sicherheit' => 90], 'c' => 'alt'];

        $this->assertSame(['a' => 'x', 'b' => '', 'c' => 'alt'], Feldantwort::werte($roh));
        $this->assertSame(['a' => 100], Feldantwort::sicherheit($roh), 'leere Felder und alte Antworten ohne Sicherheit fallen weg');
        $this->assertStringContainsString('"a": {"wert": "", "sicherheit": 0}', Feldantwort::struktur(['a', 'b']));
    }
}

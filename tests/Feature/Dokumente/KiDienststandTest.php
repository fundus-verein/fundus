<?php

declare(strict_types=1);

namespace Tests\Feature\Dokumente;

use App\Dokumente\Erkennung\KiDienststand;
use App\Dokumente\Erkennung\KiDienstwahl;
use App\Dokumente\Erkennung\Sprachmodell;
use App\Filament\Seiten\Verwaltung\Einrichtung;
use App\Vereinsparameter\Vereinsparameter;
use App\Zugang\Rolle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Zugang\MitRollen;
use Tests\TestCase;

/**
 * „Welche KI läuft warum“ (23.11.2026): Auf der Hauptinstallation las Ollama, weil der Schlüssel als
 * VISION_API_KEY in der .env stand. Der Stand nennt jede Bedingung einzeln, merkt sich Rückfälle mit dem Grund von
 * Mistral und zeigt beides in der Einrichtung. Kein echter Aufruf: Http::fake.
 */
final class KiDienststandTest extends TestCase
{
    use DatabaseTransactions;
    use MitRollen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-02 10:00');
        config(['services.ki.url' => null, 'services.mistral.schluessel' => null]);
        Cache::forget(KiDienststand::RUECKFALL);
        Cache::forget(KiDienststand::TEST);
        app(Vereinsparameter::class)->festlegen('dokumente.ki_ocr_dienst', '2027-01-01', KiDienstwahl::MISTRAL, heute: '2027-01-01');
        app(Vereinsparameter::class)->festlegen('dokumente.ki_eingang', '2027-01-01', true, heute: '2027-01-01');
    }

    #[Test]
    public function ohne_schluessel_nennt_der_stand_genau_die_fehlende_bedingung(): void
    {
        $stand = app(KiDienststand::class)->stand();

        $this->assertFalse($stand['mistral']);
        $this->assertSame([true, false, true], array_column($stand['bedingungen'], 'erfuellt'));
        $this->assertStringContainsString('MISTRAL_API_KEY', $stand['bedingungen'][1]['abhilfe']);
        $this->assertSame('fehlt', $stand['schluessel']);
        $this->assertSame('lokal (Tesseract, ohne Sprachmodell)', $stand['gewaehlt']);

        config(['services.mistral.schluessel' => 'test-schluessel-abcd']);
        $stand = app(KiDienststand::class)->stand();
        $this->assertTrue($stand['mistral']);
        $this->assertSame('gesetzt, endet auf …abcd', $stand['schluessel'], 'nie der ganze Schlüssel');
    }

    #[Test]
    public function ein_rueckfall_auf_ollama_wird_mit_dem_grund_von_mistral_gemerkt(): void
    {
        config(['services.mistral.schluessel' => 'test-schluessel', 'services.ki.url' => 'http://ki:11434']);
        Http::fake([
            'api.mistral.ai/*' => Http::response(['object' => 'error', 'message' => 'Invalid model: mistral-gibtsnicht'], 400),
            'ki:11434/api/chat' => Http::response(['message' => ['content' => '{"betrag": {"wert": "3,00", "sicherheit": 70}}']]),
        ]);

        app(Sprachmodell::class)->auslesen('Anweisung', 'Text', []);

        $rueckfall = app(KiDienststand::class)->stand()['letzter_rueckfall'];
        $this->assertNotNull($rueckfall);
        $this->assertSame('Ollama statt Mistral (Felder)', $rueckfall['dienst']);
        $this->assertSame('Mistral meldet einen Fehler (HTTP 400): Invalid model: mistral-gibtsnicht', $rueckfall['meldung']);
    }

    #[Test]
    public function der_befehl_zeigt_die_wahl_und_testet_auf_wunsch(): void
    {
        config(['services.mistral.schluessel' => 'test-schluessel']);
        Http::fake(['api.mistral.ai/v1/chat/completions' => Http::response(['choices' => [['message' => ['content' => json_encode([
            'aussteller' => ['wert' => 'Testladen Muster GmbH', 'sicherheit' => 95], 'betrag' => ['wert' => '12,50', 'sicherheit' => 97],
        ])]]]])]);

        $lauf = $this->artisan('fundus:ki-pruefen --testen');
        $this->assertInstanceOf(PendingCommand::class, $lauf);
        $lauf->expectsOutputToContain('Gewählt: Mistral')
            ->expectsOutputToContain('Aussteller „Testladen Muster GmbH“, Betrag „12,50“')
            ->assertSuccessful()
            ->run();
    }

    #[Test]
    public function die_einrichtung_zeigt_den_stand_und_testet_mistral(): void
    {
        Filament::setCurrentPanel('verwaltung');
        $user = $this->mitZweitemFaktor($this->konto('Vorsitz'));
        $this->aktiveRolle($user, Rolle::Vorsitz);
        $this->actingAs($user);
        config(['services.mistral.schluessel' => 'test-schluessel']);
        Http::fake(['api.mistral.ai/*' => Http::response(['message' => 'Unauthorized'], 401)]);

        Livewire::withQueryParams(['reiter' => 'verein'])->test(Einrichtung::class)
            ->assertDontSee('KI-Dienst für Dokumente: Stand')
            ->assertActionHidden('mistralTesten');
        Livewire::withQueryParams(['reiter' => 'dokumente'])->test(Einrichtung::class)
            ->assertSee('KI-Dienst für Dokumente: Stand')
            ->assertSeeText('Gewählt: Mistral (Bildmodell: Seiten, Teilung, Felder)')
            ->callAction('mistralTesten')
            ->assertNotified('Mistral antwortet nicht')
            ->assertSee('Mistral lehnt den Schlüssel ab');
    }
}

<?php

declare(strict_types=1);

namespace App\Berichte\Ki;

use App\Dokumente\Erkennung\OllamaSprachmodell;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Text über das lokale Sprachmodell im Compose-Dienst „ki“ (Ollama). Nichts verlässt den Server. Erreichbar ist
 * der Dienst nur aus dem Hintergrund (Netz „ki“), darum schreibt ein Auftrag in der Warteschlange den Entwurf
 * (App\Jobs\JahresberichtEntwurfSchreiben). Ein 4B-Modell auf der CPU braucht dafür einige Minuten.
 */
final class OllamaTextmodell implements Textmodell
{
    /** Platz für Anweisung, Kennzahlen und einen Text von etwa 600 Wörtern */
    private const int KONTEXT = 8192;

    public function eingerichtet(): bool
    {
        return $this->url() !== null;
    }

    public function verfahren(): string
    {
        return 'ollama:'.$this->modell();
    }

    public function schreiben(string $anweisung, string $daten): string
    {
        $url = $this->url() ?? throw new \RuntimeException('Es ist kein lokales Sprachmodell eingerichtet (KI_URL in der .env).');
        try {
            $antwort = Http::timeout((int) config('services.ki.zeitgrenze', 600))->connectTimeout(5)->acceptJson()
                ->post($url.'/api/chat', [
                    'model' => $this->modell(),
                    'stream' => false,
                    'think' => false,
                    'keep_alive' => (string) config('services.ki.haltezeit', '2m'),
                    'options' => ['temperature' => 0.3, 'num_ctx' => self::KONTEXT],
                    'messages' => [
                        ['role' => 'system', 'content' => $anweisung],
                        ['role' => 'user', 'content' => $daten.OllamaSprachmodell::OHNE_NACHDENKEN],
                    ],
                ]);
        } catch (ConnectionException $e) {
            throw new \RuntimeException('Das Sprachmodell antwortet nicht: '.$e->getMessage(), previous: $e);
        }
        if ($antwort->status() === 404) {
            throw new \RuntimeException('Das Modell '.$this->modell().' ist nicht geladen (./fundus ki-modell).');
        }
        if (! $antwort->successful()) {
            throw new \RuntimeException('Das Sprachmodell meldet einen Fehler (HTTP '.$antwort->status().').');
        }
        // Qwen3 setzt trotz Schaltwort manchmal einen leeren Denkblock davor
        $text = trim((string) preg_replace('/<think>.*?<\/think>/s', '', (string) $antwort->json('message.content')));
        if ($text === '') {
            throw new \RuntimeException('Das Sprachmodell hat keinen Text geliefert.');
        }

        return $text;
    }

    private function url(): ?string
    {
        $url = config('services.ki.url');

        return is_string($url) && trim($url) !== '' ? rtrim(trim($url), '/') : null;
    }

    private function modell(): string
    {
        return (string) config('services.ki.modell', 'qwen3:4b');
    }
}

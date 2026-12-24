<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Sprachmodell über Ollama im eigenen Compose-Dienst „ki“ (21.11.2026: Qwen3 4B auf der CPU).
 *
 * Die Daten verlassen den Server nicht. Darum wird hier auch nichts geschwärzt: Die IBAN muss im Vorschlag für
 * die Aufnahme lesbar bleiben (21.11.2026). Geschwärzt wird nur vor einem externen Dienst (E-15).
 *
 * Gefragt wird über /api/chat mit:
 *   format       das JSON-Schema der Antwort. Ollama zwingt das Modell in genau diese Form (structured outputs),
 *                ein Zerlegen freier Antworten entfällt.
 *   think false  Qwen3 denkt sonst erst ausführlich nach; für das Abschreiben von Feldern bringt das nichts
 *                und kostet auf der CPU ein Vielfaches an Zeit.
 *   /no_think    zusätzlich am Ende der Frage: Die Messung auf der Entwicklungs-VM (21.11.2026) zeigte, dass Qwen3 4B
 *                trotz think false erst über 100 Tokens „nachdenkt“ (bei 5–6 Tokens/s auf der CPU rund 20 Sekunden).
 *                Das Schaltwort in der Nachricht stellt das bei den Qwen3-Modellen ab; andere Modelle lesen es als Text
 *                und übergehen es.
 *   temperature 0  dieselbe Seite gibt dieselbe Antwort.
 *   keep_alive   das Modell bleibt nur kurz im Speicher (config/services.php, ki.haltezeit).
 */
final class OllamaSprachmodell implements Sprachmodell
{
    /** Platz für Anweisung, Text von zwei Seiten und Antwort; mehr kostet nur Speicher */
    private const int KONTEXT = 8192;

    /** Schaltwort der Qwen3-Modelle gegen das Vorab-Nachdenken (siehe oben) */
    public const string OHNE_NACHDENKEN = "\n\n/no_think";

    public function eingerichtet(): bool
    {
        return $this->url() !== null;
    }

    public function verfahren(): string
    {
        return 'ollama:'.$this->modell();
    }

    public function auslesen(string $anweisung, string $text, array $schema): array
    {
        $url = $this->url() ?? throw new \RuntimeException('Es ist kein Sprachmodell eingerichtet (KI_URL in der .env).');

        try {
            $antwort = Http::timeout((int) config('services.ki.zeitgrenze', 600))->connectTimeout(5)->acceptJson()
                ->post($url.'/api/chat', [
                    'model' => $this->modell(),
                    'stream' => false,
                    'think' => false,
                    'format' => $schema,
                    'keep_alive' => (string) config('services.ki.haltezeit', '2m'),
                    'options' => ['temperature' => 0, 'num_ctx' => self::KONTEXT],
                    'messages' => [
                        ['role' => 'system', 'content' => $anweisung],
                        ['role' => 'user', 'content' => $text.self::OHNE_NACHDENKEN],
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
        $inhalt = $antwort->json('message.content');
        $daten = is_string($inhalt) ? json_decode($inhalt, true) : null;
        if (! is_array($daten)) {
            throw new \RuntimeException('Die Antwort des Sprachmodells ist kein gültiges JSON.');
        }

        /** @var array<string, mixed> $daten */
        return $daten;
    }

    private function url(): ?string
    {
        $url = config('services.ki.url');

        return is_string($url) && trim($url) !== '' ? rtrim(trim($url), '/') : null;
    }

    private function modell(): string
    {
        $modell = config('services.ki.modell');

        return is_string($modell) && trim($modell) !== '' ? trim($modell) : 'qwen3:4b';
    }
}

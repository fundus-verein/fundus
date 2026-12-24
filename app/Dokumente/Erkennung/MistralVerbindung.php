<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Der Draht zu Mistral AI (E-15, E-41, E-43): Schlüssel, Adresse, Aufruf und verständliche Fehlertexte an einer
 * Stelle. Vorher hatten Bildleser, MistralSprachmodell, MistralTexterkenner und Berichte\Ki\MistralTextmodell je
 * eine eigene Kopie davon (Analyse Entschlackung 27.11.2026). Welches Modell und welche Daten gesendet werden,
 * entscheidet weiter die jeweilige Klasse.
 */
final class MistralVerbindung
{
    public static function schluessel(): ?string
    {
        $schluessel = config('services.mistral.schluessel');

        return is_string($schluessel) && trim($schluessel) !== '' ? trim($schluessel) : null;
    }

    public static function eingerichtet(): bool
    {
        return self::schluessel() !== null;
    }

    /** Ein Modell aus config/services.php (z. B. felder_modell), sonst die Vorgabe */
    public static function modell(string $einstellung, string $vorgabe): string
    {
        $modell = config('services.mistral.'.$einstellung);

        return is_string($modell) && trim($modell) !== '' ? trim($modell) : $vorgabe;
    }

    /**
     * Ein Aufruf an die Schnittstelle. $dienst steht in jeder Fehlermeldung („Mistral“, „Mistral OCR“).
     * $einheiten zählt KiDienststand mit (null = nicht zählen, z. B. beim Jahresbericht).
     *
     * @param  array<string, mixed>  $nutzlast
     *
     * @throws \RuntimeException wenn Mistral nicht eingerichtet ist, nicht antwortet oder ablehnt
     */
    public static function senden(string $pfad, array $nutzlast, string $dienst = 'Mistral', ?int $einheiten = null, ?int $zeitgrenze = null): Response
    {
        $schluessel = self::schluessel() ?? throw new \RuntimeException($dienst.' ist nicht eingerichtet (MISTRAL_API_KEY in der .env).');
        try {
            $antwort = Http::timeout($zeitgrenze ?? (int) config('services.mistral.zeitgrenze', 90))->connectTimeout(10)->acceptJson()
                ->withToken($schluessel)
                ->post(self::url().'/'.ltrim($pfad, '/'), $nutzlast);
        } catch (ConnectionException $e) {
            throw new \RuntimeException($dienst.' antwortet nicht: '.$e->getMessage(), previous: $e);
        }
        if ($einheiten !== null) {
            KiDienststand::zaehlen($einheiten);
        }
        if ($antwort->status() === 401 || $antwort->status() === 403) {
            throw new \RuntimeException($dienst.' lehnt den Schlüssel ab (MISTRAL_API_KEY prüfen).');
        }
        if ($antwort->status() === 429) {
            throw new \RuntimeException($dienst.': Das Kontingent oder die Rate ist erschöpft (HTTP 429).');
        }
        if (! $antwort->successful()) {
            throw new \RuntimeException($dienst.' meldet einen Fehler (HTTP '.$antwort->status().')'.MistralFehler::grund($antwort));
        }

        return $antwort;
    }

    /**
     * Chat mit Antwort als JSON nach Schema (structured outputs, strikt; temperature 0: dieselbe Frage gibt
     * dieselbe Antwort).
     *
     * @param  string|list<array<string, mixed>>  $inhalt  Text oder Teile (Text und Bilder)
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    public static function chatJson(string $modell, string $anweisung, string|array $inhalt, array $schema, int $einheiten, ?int $zeitgrenze = null): array
    {
        $antwort = self::senden('chat/completions', [
            'model' => $modell,
            'temperature' => 0,
            'response_format' => [
                'type' => 'json_schema',
                'json_schema' => ['name' => 'antwort', 'schema' => $schema, 'strict' => true],
            ],
            'messages' => [
                ['role' => 'system', 'content' => $anweisung],
                ['role' => 'user', 'content' => $inhalt],
            ],
        ], einheiten: $einheiten, zeitgrenze: $zeitgrenze);
        $text = $antwort->json('choices.0.message.content');
        $daten = is_string($text) ? json_decode($text, true) : null;
        if (! is_array($daten)) {
            throw new \RuntimeException('Die Antwort von Mistral ist kein gültiges JSON.');
        }

        /** @var array<string, mixed> $daten */
        return $daten;
    }

    private static function url(): string
    {
        $url = config('services.mistral.url');

        return is_string($url) && trim($url) !== '' ? rtrim(trim($url), '/') : 'https://api.mistral.ai/v1';
    }
}

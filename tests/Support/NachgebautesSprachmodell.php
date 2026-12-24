<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Dokumente\Erkennung\Sprachmodell;

/**
 * Sprachmodell für Tests: antwortet mit einer festen Antwort und merkt sich, was es gefragt wurde. So laufen die
 * Tests ohne Ollama und ohne Modell (in der Cloud-Sandbox und in der CI gibt es beides nicht).
 */
final class NachgebautesSprachmodell implements Sprachmodell
{
    /** @var list<array{anweisung: string, text: string, schema: array<string, mixed>}> */
    public array $fragen = [];

    /**
     * Antwort auf die Frage nach der Anrede (Schema mit nur „anrede“); ohne Angabe antwortet das Modell darauf wie
     * auf alles andere mit $antwort.
     *
     * @var array<string, mixed>|\RuntimeException|null
     */
    public array|\RuntimeException|null $anredeAntwort = null;

    /**
     * Antwort je Frage, wenn ein Test mehrere Arten von Fragen stellt (z. B. Seitengrenzen und Belegfelder):
     * bekommt das Schema und den Text und gibt die Antwort zurück oder wirft. Ohne Angabe gilt $antwort.
     *
     * @var (\Closure(array<string, mixed>, string): array<string, mixed>)|null
     */
    public ?\Closure $antworter = null;

    /** @param  array<string, mixed>|\RuntimeException  $antwort */
    public function __construct(public array|\RuntimeException $antwort = []) {}

    public function eingerichtet(): bool
    {
        return true;
    }

    public function verfahren(): string
    {
        return 'ollama:qwen3:4b';
    }

    public function auslesen(string $anweisung, string $text, array $schema): array
    {
        $this->fragen[] = ['anweisung' => $anweisung, 'text' => $text, 'schema' => $schema];
        if ($this->antworter !== null) {
            return ($this->antworter)($schema, $text);
        }
        $antwort = $this->anredeAntwort !== null && array_keys((array) ($schema['properties'] ?? [])) === ['anrede'] ? $this->anredeAntwort : $this->antwort;
        if ($antwort instanceof \RuntimeException) {
            throw $antwort;
        }

        return $antwort;
    }
}

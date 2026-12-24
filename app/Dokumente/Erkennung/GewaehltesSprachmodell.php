<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

use Illuminate\Support\Facades\Log;

/**
 * Das Sprachmodell, das der Verein eingestellt hat (KiDienstwahl): Mistral (EU-Dienst) oder das lokale Ollama.
 *
 * Mit Mistral braucht Fundus kein lokales Modell (23.11.2026); ist Ollama trotzdem eingerichtet, springt es ein,
 * wenn Mistral nicht antwortet. Am Vorschlag steht, wer tatsächlich gelesen hat (verfahren() nach auslesen()).
 */
final class GewaehltesSprachmodell implements Sprachmodell
{
    private ?string $zuletzt = null;

    public function __construct(
        private readonly KiDienstwahl $wahl,
        private readonly MistralSprachmodell $mistral,
        private readonly OllamaSprachmodell $lokal,
    ) {}

    public function eingerichtet(): bool
    {
        return $this->wahl->mistral() || $this->lokal->eingerichtet();
    }

    public function verfahren(): string
    {
        return $this->zuletzt ?? ($this->wahl->mistral() ? $this->mistral->verfahren() : $this->lokal->verfahren());
    }

    public function auslesen(string $anweisung, string $text, array $schema): array
    {
        if ($this->wahl->mistral()) {
            try {
                $antwort = $this->mistral->auslesen($anweisung, $text, $schema);
                $this->zuletzt = $this->mistral->verfahren();

                return $antwort;
            } catch (\RuntimeException $e) {
                if (! $this->lokal->eingerichtet()) {
                    throw $e;
                }
                Log::warning('Mistral nicht erreichbar, das lokale Sprachmodell liest: '.$e->getMessage());
                KiDienststand::rueckfallMerken('Ollama statt Mistral (Felder)', $e->getMessage());
            }
        }
        // Lokales Modell: Das Qwen3-Schaltwort gegen das Nachdenken setzt OllamaSprachmodell selbst
        $antwort = $this->lokal->auslesen($anweisung, $text, $schema);
        $this->zuletzt = $this->lokal->verfahren();

        return $antwort;
    }
}

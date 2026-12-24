<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

/**
 * Felder auslesen über die Chat-Schnittstelle von Mistral AI, einem Dienst in der EU (Fachkonzept 11.9, E-15, E-41;
 * 23.11.2026).
 *
 * Nur, wenn der Verein es eingestellt hat (Vereinsparameter dokumente.ki_ocr_dienst auf Mistral, Entscheidung
 * 23.11.2026) und MISTRAL_API_KEY gesetzt ist; die Wahl trifft
 * GewaehltesSprachmodell. Der gelesene Text geht dabei ungeschwärzt an Mistral, wie das Seitenbild bei Mistral OCR
 * (E-41): Die IBAN soll gerade gelesen werden.
 *
 * Die Antwortform erzwingt `response_format` mit dem JSON-Schema im strikten Modus (structured outputs), wie `format`
 * bei Ollama. temperature 0: dieselbe Seite gibt dieselbe Antwort.
 */
final class MistralSprachmodell implements Sprachmodell
{
    public function eingerichtet(): bool
    {
        return MistralVerbindung::eingerichtet();
    }

    public function verfahren(): string
    {
        return 'mistral:'.$this->modell();
    }

    public function auslesen(string $anweisung, string $text, array $schema): array
    {
        return MistralVerbindung::chatJson($this->modell(), $anweisung, $text, $schema, 0);
    }

    private function modell(): string
    {
        return MistralVerbindung::modell('felder_modell', 'mistral-medium-latest');
    }
}

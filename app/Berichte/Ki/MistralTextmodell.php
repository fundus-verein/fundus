<?php

declare(strict_types=1);

namespace App\Berichte\Ki;

use App\Dokumente\Erkennung\MistralVerbindung;

/**
 * Text über die Chat-Schnittstelle von Mistral AI, einem Dienst in der EU (E-15; 23.11.2026, Entscheidung:
 * Vorgabe für den Jahresberichtsentwurf). Übertragen werden nur die Kennzahlen des Jahresberichts: Summen,
 * Anzahlen und Bezeichnungen von Veranstaltungen, Projekten, Antragsarten und Kategorien, keine Personendaten
 * (App\Berichte\Jahresberichte::kennzahlenText). Darum ist nichts zu schwärzen.
 */
final class MistralTextmodell implements Textmodell
{
    public function eingerichtet(): bool
    {
        return MistralVerbindung::eingerichtet();
    }

    public function verfahren(): string
    {
        return 'mistral:'.$this->modell();
    }

    public function schreiben(string $anweisung, string $daten): string
    {
        $antwort = MistralVerbindung::senden('chat/completions', [
            'model' => $this->modell(),
            'temperature' => 0.3,
            'messages' => [
                ['role' => 'system', 'content' => $anweisung],
                ['role' => 'user', 'content' => $daten],
            ],
        ]);
        $text = $antwort->json('choices.0.message.content');
        if (! is_string($text) || trim($text) === '') {
            throw new \RuntimeException('Mistral hat keinen Text geliefert.');
        }

        return trim($text);
    }

    private function modell(): string
    {
        return MistralVerbindung::modell('text_modell', 'mistral-small-latest');
    }
}

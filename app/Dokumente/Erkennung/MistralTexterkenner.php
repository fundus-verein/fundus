<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

/**
 * Texterkennung über Mistral OCR, einen Dienst in der EU (Fachkonzept 11.9, E-15, E-41). Anders als Tesseract
 * verlässt das Seitenbild dabei den Server; darum gilt:
 *
 *   - nur auf ausdrücklichen Wunsch (Vereinsparameter dokumente.ki_ocr_dienst, Vorgabe „lokal“) und nur mit
 *     MISTRAL_API_KEY in der .env,
 *   - **eine Seite je Anfrage**: Mistral sieht nie mehr als das eine Blatt, und die Abrechnung bleibt je Seite
 *     (22.11.2026: so bleibt es öfter im kostenlosen Rahmen),
 *   - das Bild wird nicht verändert und die IBAN nicht geschwärzt, weil sie gerade gelesen werden soll. Das ist die
 *     bewusste Ausnahme von der Schwärzung vor externen Diensten in E-15 (Ergänzung E-41).
 *
 * Der Dienst antwortet in Markdown (Tabellen und Ankreuzfelder bleiben erhalten); das Sprachmodell dahinter liest es
 * wie jeden anderen Text.
 */
final class MistralTexterkenner implements Texterkenner
{
    public function eingerichtet(): bool
    {
        return MistralVerbindung::eingerichtet();
    }

    public function lesen(string $bild): string
    {
        $inhalt = @file_get_contents($bild);
        if ($inhalt === false) {
            throw new \RuntimeException('Das Seitenbild lässt sich nicht lesen.');
        }
        $mime = str_ends_with(strtolower($bild), '.jpg') || str_ends_with(strtolower($bild), '.jpeg') ? 'image/jpeg' : 'image/png';

        $antwort = MistralVerbindung::senden('ocr', [
            'model' => $this->modell(),
            'document' => ['type' => 'image_url', 'image_url' => 'data:'.$mime.';base64,'.base64_encode($inhalt)],
        ], 'Mistral OCR', 1);

        // Ein Bild ist eine Seite; zur Sicherheit werden mehrere Seiten der Antwort zusammengefügt
        $seiten = $antwort->json('pages');
        if (! is_array($seiten)) {
            throw new \RuntimeException('Die Antwort von Mistral OCR hat kein erwartetes Format.');
        }
        $texte = [];
        foreach ($seiten as $seite) {
            if (is_array($seite) && is_string($seite['markdown'] ?? null)) {
                $texte[] = trim($seite['markdown']);
            }
        }

        return trim(implode("\n\n", $texte));
    }

    private function modell(): string
    {
        return MistralVerbindung::modell('ocr_modell', 'mistral-ocr-latest');
    }
}

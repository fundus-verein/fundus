<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

use Illuminate\Http\Client\Response;

/**
 * Was Mistral zu einem Fehler sagt, kurz an die Meldung gehängt (23.11.2026). Ohne den
 * Grund hieß es nur „HTTP 400“, und der Rückfall auf das lokale Modell blieb rätselhaft. Mistral antwortet mit
 * { "message": … } oder { "detail": … }; der Text enthält keine Dokumentinhalte, nur die Beschreibung der Anfrage.
 */
final class MistralFehler
{
    public static function grund(Response $antwort): string
    {
        $grund = $antwort->json('message') ?? $antwort->json('detail');
        if (is_array($grund)) {
            $grund = json_encode($grund, JSON_UNESCAPED_UNICODE);
        }
        if (! is_string($grund) || trim($grund) === '') {
            return '.';
        }

        return ': '.mb_strimwidth(trim($grund), 0, 300, '…');
    }
}

<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

use App\Vereinsparameter\Vereinsparameter;

/**
 * Welcher Dienst liest die Dokumente: lokal (Tesseract + Ollama) oder Mistral (EU-Dienst)? Ein Schalter für alles
 * (Vereinsparameter dokumente.ki_ocr_dienst; 23.11.2026, Entscheidung „immer Mistral, wenn OCR Mistral“):
 * Texterkennung, Belegfelder, Aufnahme sowie Teilung und Klasse im Eingang.
 *
 * Mistral nur mit ausdrücklicher Einstellung UND Schlüssel (E-41): Fehlt MISTRAL_API_KEY, bleibt es lokal, nie
 * umgekehrt.
 */
final readonly class KiDienstwahl
{
    /** Werte des Vereinsparameters (unverändert seit PR #244, damit eingetragene Werte weiter gelten) */
    public const string LOKAL = 'lokal (Tesseract)';

    public const string MISTRAL = 'Mistral OCR (EU-Dienst)';

    public function __construct(private Vereinsparameter $parameter) {}

    /**
     * Mistral liest, wenn er eingestellt ist, der Schlüssel da ist und überhaupt eine KI eingeschaltet ist (KI im
     * Posteingang oder KI-Vorbelegung der Aufnahme). Ohne eingeschaltete KI liest die Texterkennung für die
     * Erkennungsregeln des Eingangs lokal, wie vor der Einstellung.
     */
    public function mistral(?string $tag = null): bool
    {
        $tag ??= now()->toDateString();

        return $this->parameter->wert('dokumente.ki_ocr_dienst', $tag) === self::MISTRAL
            && MistralVerbindung::eingerichtet()
            && ($this->parameter->wert('dokumente.ki_eingang', $tag) === true || $this->parameter->wert('dokumente.ki_vorbelegung', $tag) === true);
    }
}

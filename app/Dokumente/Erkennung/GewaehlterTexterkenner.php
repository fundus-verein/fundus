<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

use Illuminate\Support\Facades\Log;

/**
 * Texterkennung, wie der Verein es eingestellt hat (KiDienstwahl): Mistral OCR (EU-Dienst, eine Seite je Anfrage)
 * oder Tesseract auf dem Server. Antwortet Mistral nicht, liest Tesseract (E-41: Rückfall immer nach lokal).
 *
 * Gilt für Belege und den Eingang (Teilung, Klasse); die Aufnahme wählt seit PR #244 selbst und gleich.
 *
 * Mehrere Seiten: lokal gleichzeitig (Tesseract-Prozesse), mit Mistral eine Anfrage nach der anderen, je Seite mit
 * Rückfall auf Tesseract.
 */
final class GewaehlterTexterkenner implements MehrfachTexterkenner
{
    private ?string $zuletzt = null;

    public function __construct(
        private readonly KiDienstwahl $wahl,
        private readonly MistralTexterkenner $mistral,
        private readonly TesseractTexterkenner $lokal,
    ) {}

    public function lesen(string $bild): string
    {
        if ($this->wahl->mistral()) {
            try {
                $text = $this->mistral->lesen($bild);
                $this->zuletzt = 'mistral-ocr';

                return $text;
            } catch (\RuntimeException $e) {
                Log::warning('Mistral OCR nicht erreichbar, Tesseract liest die Seite: '.$e->getMessage());
                KiDienststand::rueckfallMerken('Tesseract statt Mistral OCR', $e->getMessage());
            }
        }
        $this->zuletzt = 'tesseract';

        return $this->lokal->lesen($bild);
    }

    public function mehrereLesen(array $bilder, int $gleichzeitig, ?callable $fortschritt = null): array
    {
        if (! $this->wahl->mistral()) {
            $this->zuletzt = 'tesseract';

            return $this->lokal->mehrereLesen($bilder, $gleichzeitig, $fortschritt);
        }
        $texte = [];
        foreach ($bilder as $seite => $bild) {
            $texte[$seite] = $this->lesen($bild);
            if ($fortschritt !== null) {
                $fortschritt(count($texte), count($bilder), $seite, $texte[$seite]);
            }
        }

        return $texte;
    }

    /** Für den Nachweis am Vorschlag: womit zuletzt gelesen wurde, sonst womit gelesen würde */
    public function verfahren(): string
    {
        return $this->zuletzt ?? ($this->wahl->mistral() ? 'mistral-ocr' : 'tesseract');
    }
}

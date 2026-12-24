<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Dokumente\Erkennung\Texterkenner;

/** Texterkennung für Tests: liefert immer denselben (erfundenen) Text, ohne Tesseract */
final class FesterTexterkenner implements Texterkenner
{
    public int $aufrufe = 0;

    public function __construct(private readonly string $text = "Beitrittserklärung\nFrau Erika Mustermann\nMusterweg 1, 68159 Mannheim") {}

    public function lesen(string $bild): string
    {
        $this->aufrufe++;

        return $this->text;
    }
}

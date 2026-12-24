<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

/** Eine Erkennungsregel, die auf einen Text gepasst hat. */
final readonly class Regeltreffer
{
    public function __construct(
        /** Schlüssel der Dokumentklasse */
        public string $dokumentklasse,
        /** das Stichwort der Regel, so wie der Verein es gepflegt hat */
        public string $stichwort,
    ) {}
}

<?php

declare(strict_types=1);

namespace App\Kassenbuch\Kontoauszug;

/**
 * Was Fundus aus dem Text eines PDF-Kontoauszugs gelesen hat (Fachkonzept 10.7). Null heißt: nicht sicher erkannt, dann
 * füllt ein Mensch das Feld aus. Geraten wird nichts.
 */
final readonly class PdfAngaben
{
    /** @param  string|null  $endsaldo  mit Punkt, z. B. "-12.30" */
    public function __construct(
        public ?string $iban = null,
        public ?string $nummer = null,
        public ?int $jahr = null,
        public ?string $von = null,
        public ?string $bis = null,
        public ?string $endsaldo = null,
    ) {}
}

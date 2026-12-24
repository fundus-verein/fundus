<?php

declare(strict_types=1);

namespace App\Veranstaltungen;

/** Ein Termin für Monatsansicht und Kalender-Abo; Zeiten in Ortszeit des Vereins („2026-06-30 19:00:00“) */
final readonly class Termin
{
    public function __construct(
        public string $schluessel,
        public string $art,
        public string $titel,
        public string $beginn,
        public ?string $ende,
        public ?string $ort,
        public bool $abgesagt,
        public string $url = '',
    ) {}
}

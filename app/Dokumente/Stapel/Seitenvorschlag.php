<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

/** Was das System für eine Seite vorschlägt (Rolle, beginnt hier ein Dokument, wird sie weggelassen). */
final readonly class Seitenvorschlag
{
    public function __construct(
        public int $seite,
        /** Anfang, Leer oder Ohne Kennung (stapelanalyse_seite.rolle; „Folge“ und „Trenner“ stammen aus Lesungen mit QR-Code bis 24.11.2026) */
        public string $rolle,
        public bool $beginntDokument,
        public bool $ausgeschlossen,
    ) {}
}

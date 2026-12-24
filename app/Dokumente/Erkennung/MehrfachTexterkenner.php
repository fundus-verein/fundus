<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

/**
 * Texterkennung, die mehrere Seiten auf einmal lesen kann (26.11.2026: Stapel lesen dauerte zu lange). Eigene
 * Schnittstelle neben {@see Texterkenner}, damit einfache Verfahren und Test-Attrappen weiter nur lesen() brauchen;
 * wer sie nicht hat, liest Fundus Seite für Seite ({@see Texterkennung::mehrere()}).
 */
interface MehrfachTexterkenner extends Texterkenner
{
    /**
     * @param  array<int, string>  $bilder  Seitennummer => Pfad des Seitenbilds
     * @param  int  $gleichzeitig  höchstens so viele Seiten auf einmal
     * @param  (callable(int $fertig, int $gesamt, int $seite, string $text): void)|null  $fortschritt  nach jeder fertigen Seite, mit ihrem Text
     * @return array<int, string> Seitennummer => gelesener Text
     *
     * @throws \RuntimeException wenn das Verfahren nicht läuft
     */
    public function mehrereLesen(array $bilder, int $gleichzeitig, ?callable $fortschritt = null): array;
}

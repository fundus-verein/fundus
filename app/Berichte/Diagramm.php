<?php

declare(strict_types=1);

namespace App\Berichte;

/**
 * Ein Diagramm in einem Bericht (Fachkonzept 16). Fundus zeichnet Diagramme selbst als SVG, ohne Bibliothek im Browser:
 * kein fremder Code (TOMs), und dasselbe Bild geht auf den Bildschirm und ins PDF (Typst bettet SVG ein). In
 * XLSX/ODS stehen nur die Tabellen mit denselben Zahlen.
 */
interface Diagramm
{
    public function titel(): string;

    /**
     * Das Diagramm als eigenständiges SVG.
     *
     * @param  (\Closure(array<string, mixed>): ?string)|null  $verweisZuUrl  macht aus einem Verweis (Prüfpfad, wie
     *                                                                        Tabelle::$verweise) einen Link; null im PDF
     */
    public function svg(?\Closure $verweisZuUrl = null): string;
}

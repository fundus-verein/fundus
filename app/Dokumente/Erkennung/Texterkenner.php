<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

/**
 * Text aus einem Seitenbild lesen (OCR). Eine Schnittstelle, damit Tests ohne Programm auskommen und
 * später ein anderes Verfahren möglich bleibt. Gemeinsame Basis für die Stapelerkennung (11.9) und
 * die Rechnungserkennung (10.6.1).
 */
interface Texterkenner
{
    /**
     * @param  string  $bild  Pfad einer Bilddatei (PNG)
     * @return string der gelesene Text, leer wenn nichts zu lesen war
     *
     * @throws \RuntimeException wenn das Verfahren nicht läuft (z. B. Programm fehlt)
     */
    public function lesen(string $bild): string;
}

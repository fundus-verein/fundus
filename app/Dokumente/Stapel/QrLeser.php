<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

/**
 * Liest den QR-Code von einer Seite. Eine Schnittstelle, damit die Erkennung austauschbar bleibt
 * (z. B. gegen ein Programm, das schwache Scans besser liest), ohne den Rest anzufassen.
 */
interface QrLeser
{
    /**
     * @param  string  $bild  Pfad einer PNG-Datei mit der ganzen Seite
     * @return string|null der Text des Codes, null wenn keiner lesbar war
     */
    public function lesen(string $bild): ?string;
}

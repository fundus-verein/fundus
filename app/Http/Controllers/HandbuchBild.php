<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Handbuch\Handbuch;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Ein Bild des Handbuchs (docs/handbuch/bilder) für die Handbuchseite in Fundus. Nur angemeldet wie jede Seite der
 * Verwaltung: Die Bilder zeigen erfundene Daten, aber das Handbuch gehört zur Anwendung, nicht ins Internet.
 *
 * Die Route lässt nur Dateinamen nach Handbuch::BILD_MUSTER durch (keine Pfade), und Dunkel-Bilder gibt es hier
 * nicht: Fundus zeigt das Handbuch hell (20.11.2026).
 */
final class HandbuchBild
{
    public function __invoke(string $datei): BinaryFileResponse
    {
        $pfad = Handbuch::ordner().'/bilder/'.$datei;
        abort_if(str_ends_with($datei, '-dunkel.png') || ! is_file($pfad), 404);

        return response()->file($pfad, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

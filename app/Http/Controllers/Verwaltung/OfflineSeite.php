<?php

declare(strict_types=1);

namespace App\Http\Controllers\Verwaltung;

use Illuminate\Http\Response;

/**
 * Seite „Keine Verbindung zum Server“ der installierten Verwaltung. Der Service Worker speichert sie beim Einrichten
 * und zeigt sie, wenn beim Öffnen einer Seite das Netz fehlt. Darum ohne Daten, ohne Sitzung und ohne fremde Dateien.
 */
final class OfflineSeite
{
    public function __invoke(): Response
    {
        return response()->view('verwaltung.offline', status: 200, headers: ['Cache-Control' => 'no-cache']);
    }
}

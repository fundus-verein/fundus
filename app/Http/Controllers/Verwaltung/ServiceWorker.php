<?php

declare(strict_types=1);

namespace App\Http\Controllers\Verwaltung;

use App\Support\Version;
use Composer\InstalledVersions;
use Illuminate\Http\Response;

/**
 * Liefert den Service Worker der Verwaltung (resources/js/service-worker.js) mit eingesetztem Cache-Namen.
 *
 * Der Name enthält den Stand von Code (Release/Commit), Oberfläche (Vite-Manifest) und Filament: Nach jedem Update
 * gibt es einen neuen Namen, der Worker räumt die alten Dateien weg. Er selbst wird nie zwischengespeichert
 * (no-cache), damit der Browser Updates sofort findet. Er liegt unter /verwaltung/app/, wirkt aber für die ganze
 * Verwaltung (Service-Worker-Allowed), nicht für Portal und Formulare.
 */
final class ServiceWorker
{
    public function __invoke(): Response
    {
        $quelle = (string) file_get_contents(resource_path('js/service-worker.js'));

        return response(strtr($quelle, [
            '__CACHE__' => self::cachename(),
            '__OFFLINE__' => route('verwaltung.app.offline', absolute: false),
        ]), 200, [
            'Content-Type' => 'text/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache',
            'Service-Worker-Allowed' => '/verwaltung/',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function cachename(): string
    {
        $vite = public_path('build/manifest.json');
        $stand = implode('|', [
            Version::release() ?? '',
            Version::commit() ?? '',
            is_file($vite) ? (string) md5_file($vite) : '',
            InstalledVersions::getVersion('filament/filament') ?? '',
        ]);

        return 'fundus-'.substr(hash('sha256', $stand), 0, 16);
    }
}

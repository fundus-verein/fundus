<?php

declare(strict_types=1);

namespace App\Http\Controllers\Verwaltung;

use App\Kommunikation\Erscheinungsbild;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Http\JsonResponse;

/**
 * Web-App-Manifest der Verwaltung (30.11.2026, Fachkonzept 19, E-54): Damit lässt sich die Verwaltung in Chrome,
 * Edge und Safari als App installieren und läuft in einem eigenen Fenster ohne Adressleiste.
 *
 * Öffentlich, ohne Anmeldung und ohne Sitzung: Der Browser holt das Manifest ohne Cookies. Es enthält nur, was die
 * Anmeldeseite ohnehin zeigt (Vereinsname, Logo).
 *
 *  - Bereich (scope) nur /verwaltung/: Portal und öffentliche Formulare öffnen sich weiter im Browser.
 *  - „window-controls-overlay“: In Chrome und Edge am Rechner rücken Reiter und Suche in die Titelleiste
 *    (filament.teile.titelleiste); sonst „standalone“, also eigenes Fenster mit schmaler Titelleiste.
 *  - Symbol: das Vereinslogo (30.11.2026), ohne Logo das Fundus-„F“. Das Favicon im Browser-Reiter bleibt das
 *    „F“, damit man Verwaltung und Portal unterscheidet.
 */
final class AppManifest
{
    /** Farbe der Titelleiste: das Teal des Fundus-Symbols (public/favicon.svg) */
    public const string FARBE = '#0f766e';

    public function __invoke(Vereinsparameter $parameter): JsonResponse
    {
        $heute = now()->toDateString();
        $verein = trim((string) $parameter->wert('verein.name', $heute));

        return response()->json([
            'id' => '/verwaltung/',
            'name' => $verein === '' ? 'Fundus' : 'Fundus · '.$verein,
            'short_name' => 'Fundus',
            'description' => 'Verwaltung des Vereins',
            'lang' => 'de',
            'dir' => 'ltr',
            'start_url' => '/verwaltung',
            'scope' => '/verwaltung/',
            'display' => 'standalone',
            'display_override' => ['window-controls-overlay', 'standalone'],
            'theme_color' => self::FARBE,
            'background_color' => '#ffffff',
            'icons' => self::symbole($heute),
        ], 200, [
            'Content-Type' => 'application/manifest+json',
            'Cache-Control' => 'no-cache',
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Symbole in 192 und 512 px, je normal und „maskable“. Die Logoversion hängt an der Adresse, damit ein neues Logo
     * nicht im Zwischenspeicher hängen bleibt.
     *
     * @return list<array{src: string, sizes: string, type: string, purpose: string}>
     */
    public static function symbole(string $tag): array
    {
        $version = Erscheinungsbild::logoVersion($tag);
        $symbole = [];
        foreach ([192, 512] as $groesse) {
            foreach (['any' => '', 'maskable' => '-maskable'] as $zweck => $endung) {
                $symbole[] = [
                    'src' => AppSymbol::adresse($groesse, $zweck === 'maskable', $version),
                    'sizes' => "{$groesse}x{$groesse}",
                    'type' => 'image/png',
                    'purpose' => $zweck,
                ];
            }
        }

        return $symbole;
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Verwaltung;

use App\Kommunikation\Erscheinungsbild;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Symbol der installierten Verwaltung (AppManifest) und für den Startbildschirm (apple-touch-icon): das am Tag gültige
 * Vereinslogo, quadratisch (Erscheinungsbild::appSymbol). Ohne Logo die festen Bilder des Fundus-„F“ aus
 * public/app-symbole. Öffentlich wie das Manifest; das Logo steht ohnehin auf Anmeldeseite und Portal.
 */
final class AppSymbol
{
    /** Erlaubte Kantenlängen: 180 (Apple), 192 und 512 (Manifest) */
    public const array GROESSEN = [180, 192, 512];

    public static function adresse(int $groesse, bool $maskable = false, ?int $logoVersion = null): string
    {
        $pfad = "/verwaltung/app/symbol-{$groesse}".($maskable ? '-maskable' : '').'.png';

        return $logoVersion === null ? $pfad : $pfad.'?v='.$logoVersion;
    }

    public function __invoke(Request $request, string $groesse, ?string $maskable = null): Response
    {
        $kante = (int) $groesse;
        abort_unless(in_array($kante, self::GROESSEN, true), 404);
        $maske = $maskable !== null;
        $heute = now()->toDateString();

        $version = Erscheinungsbild::logoVersion($heute);
        $etag = '"'.($version ?? 'fundus').'-'.$kante.($maske ? '-m' : '').'"';
        $kopf = [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
            'ETag' => $etag,
            'X-Content-Type-Options' => 'nosniff',
        ];
        if ($request->headers->get('If-None-Match') === $etag) {
            return response('', 304, $kopf);
        }

        $png = $version === null ? null : Erscheinungsbild::appSymbol($heute, $kante, $maske);
        if ($png === null) {
            // Fundus-„F“: 180 und 192 aus demselben Bild, der Browser verkleinert
            $png = (string) file_get_contents(public_path('app-symbole/fundus-'.($kante === 512 ? 512 : 192).($maske ? '-maskable' : '').'.png'));
        }

        return response($png, 200, $kopf);
    }
}

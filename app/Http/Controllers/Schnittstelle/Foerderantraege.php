<?php

declare(strict_types=1);

namespace App\Http\Controllers\Schnittstelle;

use App\Antraege\Antragsarten;
use App\Schnittstellen\Foerderantragseingang;
use App\Schnittstellen\Foerderantragsformat;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;

/**
 * Schnittstelle für bewilligte Förderanträge (Fachkonzept 13.3; Beschreibung für den Betreiber der Plattform:
 * docs/technik/schnittstelle-foerderantraege.md).
 *
 *   POST /portal/api/v1/foerderantraege              JSON (application/json) oder multipart/form-data mit dem Teil
 *                                                    `antrag` (JSON) und den Dateien `anlagen[]`
 *   GET  /portal/api/v1/foerderantraege/{nummer}     Stand eines Antrags
 *   GET  /portal/api/v1/antragsarten                 erlaubte Werte für `antragsart`
 */
final class Foerderantraege
{
    public function __construct(private readonly Foerderantragseingang $eingang) {}

    public function einreichen(Request $request): JsonResponse
    {
        $daten = $request->isJson() ? $request->json()->all() : json_decode((string) $request->input('antrag', ''), true);
        if (! is_array($daten) || array_is_list($daten)) {
            return self::antwort(400, ['meldung' => 'Erwartet wird ein JSON-Objekt (als Rumpf oder im Teil „antrag“).']);
        }
        // Mehrere Dateien als anlagen[]; eine einzelne Datei unter „anlagen“ zählt auch
        $dateien = $request->file('anlagen');
        $dateien = $dateien instanceof UploadedFile ? [$dateien] : array_values(is_array($dateien) ? $dateien : []);

        [$status, $antwort] = $this->eingang->einreichen($request->attributes->get('schnittstelle'), $daten, $dateien);

        return self::antwort($status, $antwort);
    }

    public function stand(Request $request, string $nummer): JsonResponse
    {
        $stand = $this->eingang->stand((int) $request->attributes->get('schnittstelle')->id, $nummer);

        return $stand === null ? self::antwort(404, ['meldung' => "Ein Antrag mit der Nummer {$nummer} ist hier nicht eingegangen."]) : self::antwort(200, $stand);
    }

    public function antragsarten(): JsonResponse
    {
        $heute = now()->toDateString();
        $bezeichnung = app(Antragsarten::class)->auswahl($heute);

        return self::antwort(200, ['antragsarten' => array_map(fn (string $schluessel, int $id): array => ['schluessel' => $schluessel, 'bezeichnung' => $bezeichnung[$id] ?? $schluessel],
            array_keys(Foerderantragsformat::antragsarten($heute)), Foerderantragsformat::antragsarten($heute))]);
    }

    /** @param  array<string, mixed>  $inhalt */
    private static function antwort(int $status, array $inhalt): JsonResponse
    {
        // Antworten enthalten Stand und Beträge: nicht zwischenspeichern
        return response()->json($inhalt, $status, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE);
    }
}

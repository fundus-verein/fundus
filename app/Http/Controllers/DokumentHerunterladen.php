<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Dokumente\Dokumente;
use App\Dokumente\Sichtbarkeit;
use App\Dokumente\Tiffanzeige;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Eine Dokumentversion herunterladen bzw. im Browser ansehen (Fachkonzept 11.7).
 *
 * Die Dateien liegen nie unter einer öffentlichen Adresse. Diese Route prüft bei jedem Abruf,
 * ob die angemeldete Person die Dokumentklasse sehen darf, und vergleicht die Datei mit ihrer
 * Prüfsumme: Passt sie nicht, wird sie nicht ausgeliefert (Unveränderbarkeit, GoBD).
 *
 * PDF und Bilder zeigt der Dialog „Ansehen“ in einem Rahmen der eigenen Seite (23.11.2026: Vorschau im Dialog
 * statt Download). Darum erlauben diese Antworten `frame-ancestors 'self'` wie die PDF-Vorschau; mit ?herunterladen=1
 * kommt die Datei als Download. Eine TIFF-Datei kommt zum Ansehen als PDF (Tiffanzeige, 4.12.2026); heruntergeladen
 * wird immer das Original.
 */
final class DokumentHerunterladen
{
    /** Diese Typen zeigt der Browser selbst an; alles andere (XML) wird nur heruntergeladen. */
    private const array ANZEIGEN = ['application/pdf', 'image/jpeg', 'image/png'];

    public function __invoke(Request $request, int $version, Sichtbarkeit $sichtbarkeit, Tiffanzeige $tiff): StreamedResponse|BinaryFileResponse
    {
        $eintrag = DB::table('dokument_version as v')
            ->join('dokument as d', 'd.id', '=', 'v.dokument_id')
            ->where('v.id', $version)
            ->select('v.*', 'd.dokumentklasse')
            ->first();

        // Nicht vorhanden und nicht sichtbar sehen gleich aus, damit niemand Nummern abtasten kann
        $userId = $request->user()?->getAuthIdentifier();
        abort_if($eintrag === null || ! is_int($userId) || ! $sichtbarkeit->darfDokumentSehen($userId, (int) $eintrag->dokument_id), 404);

        $pfad = Dokumente::ablagepfad($eintrag->sha256);
        $ablage = Dokumente::ablage();
        if (! $ablage->exists($pfad) || hash_file('sha256', $ablage->path($pfad)) !== $eintrag->sha256) {
            Log::error('Dokumentdatei fehlt oder passt nicht zur Prüfsumme', ['version' => $version]);
            abort(500, 'Die Datei fehlt oder wurde verändert. Bitte die Betreuung der Installation informieren.');
        }

        $kopf = [
            'Content-Type' => $eintrag->mime,
            'X-Content-Type-Options' => 'nosniff',
            // keine Skripte, keine Formulare, kein Nachladen aus der Datei heraus; nur Fundus selbst darf sie einrahmen
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; frame-ancestors 'self'",
            // Eigene Angabe, damit das allgemeine DENY aus dem Caddyfile („?“) hier nicht greift
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cache-Control' => 'private, no-store',
        ];

        if ($eintrag->mime === Tiffanzeige::TYP && ! $request->boolean('herunterladen') && ($pdf = $tiff->alsPdf($ablage->path($pfad))) !== null) {
            $name = (string) preg_replace('/\.tiff?$/i', '', (string) $eintrag->dateiname).'.pdf';

            return response()->file($pdf, [...$kopf, 'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.addcslashes($name, '"\\').'"'])->deleteFileAfterSend();
        }

        $art = in_array($eintrag->mime, self::ANZEIGEN, true) && ! $request->boolean('herunterladen') ? 'inline' : 'attachment';

        return $ablage->response($pfad, $eintrag->dateiname, $kopf, $art);
    }
}

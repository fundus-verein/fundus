<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Kommunikation\Korrespondenz;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Eine Anlage einer Mail aus dem Vereinspostfach herunterladen (Fachkonzept 11.6), auch eine, die nicht als
 * eigenes Dokument abgelegt ist (Word, ZIP) oder in einer eingebetteten Mail steckt. Fundus liest sie bei
 * jedem Abruf aus der .eml; wer die Dokumentklasse der Mail nicht sehen darf, bekommt 404.
 *
 * Fremde Dateien zeigt der Browser nie selbst an: immer als Download, als neutraler Typ, ohne Skripte
 * (sonst könnte eine HTML-Anlage im Ursprung von Fundus laufen).
 */
final class EingangsmailAnhang
{
    public function __invoke(Request $request, int $mail, string $pfad, Korrespondenz $korrespondenz): Response
    {
        $userId = $request->user()?->getAuthIdentifier();
        try {
            $anhang = is_int($userId) ? $korrespondenz->anhang($mail, $pfad, $userId) : null;
        } catch (\DomainException $e) {
            abort(500, $e->getMessage());
        }
        // Nicht vorhanden und nicht sichtbar sehen gleich aus, damit niemand Nummern abtasten kann
        abort_if($anhang === null, 404);

        $name = $anhang['dateiname'];

        return response($anhang['inhalt'], 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'attachment; filename="'.addcslashes(preg_replace('/[^\x20-\x7E]/', '_', $name) ?? 'anlage', '"\\').'"; filename*=UTF-8\'\''.rawurlencode($name),
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

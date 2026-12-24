<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Dokumente\Dokumente;
use App\Dokumente\Sichtbarkeit;
use App\Dokumente\Stapel\Pdfwerkzeug;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

/**
 * Vorschaubild einer Seite eines Scan-Stapels, für die Prüfung der Aufteilung (Fachkonzept 11.7).
 *
 * Das Bild wird bei jedem Abruf frisch aus der PDF gerechnet und nirgends gespeichert: So liegen
 * keine zusätzlichen Kopien personenbezogener Dokumente auf der Platte, die niemand mehr löscht.
 * Zugriff wie beim Herunterladen (Recht der Dokumentklasse), dazu das Recht, Dokumente zu bearbeiten,
 * denn nur wer einen Stapel aufteilen darf, braucht seine Vorschau. Nicht vorhanden und nicht
 * erlaubt sehen gleich aus (404).
 */
final class StapelSeitenbild
{
    /**
     * Längere Kante des Kachelbilds in Bildpunkten: Die Kachel ist 19rem (304 px) hoch, doppelt für scharfe
     * Smartphone-Bildschirme. Feste Pixel statt dpi, denn Scans mit übergroßen Seitenmaßen wurden sonst riesig
     * (26.11.2026).
     */
    private const int KANTE = 640;

    /** Großansicht einer Seite (?gross=1, Lupe an der Kachel): lesbar, aber nur eine Seite auf einmal */
    private const int KANTE_GROSS = 1600;

    public function __invoke(Request $request, int $version, int $seite, Sichtbarkeit $sichtbarkeit, Pdfwerkzeug $pdf): Response
    {
        $eintrag = DB::table('stapelanalyse as a')
            ->join('dokument_version as v', 'v.id', '=', 'a.dokument_version_id')
            ->join('dokument as d', 'd.id', '=', 'v.dokument_id')
            ->where('a.dokument_version_id', $version)
            ->select('a.seitenzahl', 'v.sha256', 'v.mime', 'd.dokumentklasse', 'd.id as dokument_id')
            ->first();

        $userId = $request->user()?->getAuthIdentifier();
        abort_if(
            $eintrag === null || ! is_int($userId)
            || ! $sichtbarkeit->darfBearbeiten($userId) || ! $sichtbarkeit->darfDokumentSehen($userId, (int) $eintrag->dokument_id)
            || $seite < 1 || $seite > (int) $eintrag->seitenzahl,
            404,
        );
        // Ein Bild ist selbst die Vorschau (Eingang bearbeiten); eine XML-Datei hat keine
        abort_unless(in_array($eintrag->mime, ['application/pdf', 'image/png', 'image/jpeg'], true), 404);
        if ($eintrag->mime !== 'application/pdf') {
            $bild = Dokumente::ablage()->get(Dokumente::ablagepfad((string) $eintrag->sha256));
            abort_if($bild === null, 404);

            return new Response($bild, 200, [
                'Content-Type' => $eintrag->mime,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store',
            ]);
        }

        $ordner = sys_get_temp_dir().'/fundus-vorschau-'.bin2hex(random_bytes(8));
        mkdir($ordner, 0700);
        try {
            $datei = $ordner.'/stapel.pdf';
            try {
                Dokumente::ausDerAblageKopieren((string) $eintrag->sha256, $datei);
            } catch (\RuntimeException) {
                abort(404);
            }

            $jpeg = $pdf->vorschauAlsJpeg($datei, $seite, $request->boolean('gross') ? self::KANTE_GROSS : self::KANTE, $ordner);
        } finally {
            File::deleteDirectory($ordner);
        }

        return new Response($jpeg, 200, [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}

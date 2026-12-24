<?php

declare(strict_types=1);

namespace App\Dokumente;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * TIFF-Dokumente anzeigen (Fachkonzept 11.7, 4.12.2026, Befund B5): TIFF ist als Dokument erlaubt (alte Scanner,
 * Faxe), Browser zeigen es aber nicht an. Beim Ansehen wandelt `tiff2pdf` (Debian-Paket libtiff-tools, im Image) die
 * Datei in ein PDF; mehrseitige TIFFs werden mehrseitige PDFs. Das PDF entsteht bei jedem Abruf neu und wird nie
 * gespeichert: Original und Beleg bleibt die TIFF-Datei (GoBD, wie bei der .eml). Kein JavaScript, nichts von außen.
 *
 * Aufruf nur mit Argumentliste und Zeitlimit wie qpdf und Poppler. Klappt das Umwandeln nicht (Programm fehlt,
 * ungewöhnliche Kompression), gibt es null; dann kommt die Datei wie bisher als Download.
 */
final class Tiffanzeige
{
    public const string TYP = 'image/tiff';

    /** Sekunden; ein Fax mit 20 Seiten braucht weit unter einer Sekunde */
    private const int ZEITLIMIT = 30;

    /** @return ?string Pfad einer neuen PDF-Datei (der Aufrufer löscht sie) oder null */
    public function alsPdf(string $tiff): ?string
    {
        $ziel = tempnam(sys_get_temp_dir(), 'fundus-tiff-');
        if ($ziel === false) {
            return null;
        }
        try {
            $prozess = new Process(['tiff2pdf', '-o', $ziel, $tiff], timeout: self::ZEITLIMIT);
            $prozess->run();
            if ($prozess->isSuccessful() && (int) filesize($ziel) > 0) {
                return $ziel;
            }
            Log::warning('TIFF ließ sich nicht als PDF anzeigen', ['fehler' => mb_substr($prozess->getErrorOutput(), 0, 300)]);
        } catch (\Throwable $e) {
            Log::warning('TIFF ließ sich nicht als PDF anzeigen', ['fehler' => $e->getMessage()]);
        }
        @unlink($ziel);

        return null;
    }
}

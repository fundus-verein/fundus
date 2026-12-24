<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

use Symfony\Component\Process\Process;

/**
 * Mehrere Programmaufrufe gleichzeitig, aber höchstens N auf einmal (26.11.2026: ein Stapel von 23 Seiten
 * brauchte auf der Entwicklungs-VM 4½ Minuten, weil pdftoppm und Tesseract Seite für Seite nacheinander liefen).
 *
 * Warum Prozesse statt Threads? PHP hat keine Threads; die Arbeit machen ohnehin die Programme (pdftoppm, tesseract)
 * in eigenen Prozessen. Der Pool startet sie mit Symfony Process (Argumentliste, nie über eine Shell), schaut alle
 * 20 ms nach, wer fertig ist, und startet den nächsten. Jeder Prozess hat sein eigenes Zeitlimit.
 */
final class Prozesspool
{
    /** Wie oft der Pool nachsieht, ob ein Prozess fertig ist (Mikrosekunden) */
    private const int NACHSEHEN_ALLE = 20_000;

    /**
     * @template K of array-key
     *
     * @param  array<K, list<string>>  $befehle  Schlüssel bleiben erhalten (z. B. Seitennummer)
     * @param  callable(list<string>, Process, K): void  $fertig  wird je Befehl aufgerufen, sobald er endet (auch bei Fehler)
     * @param  array<string, string>  $umgebung  zusätzliche Umgebungsvariablen für jeden Prozess
     */
    public static function ausfuehren(array $befehle, int $gleichzeitig, int $zeitlimit, callable $fertig, array $umgebung = []): void
    {
        $gleichzeitig = max(1, $gleichzeitig);
        $warteschlange = $befehle;
        /** @var array<K, array{0: list<string>, 1: Process}> $laufend */
        $laufend = [];

        try {
            while ($warteschlange !== [] || $laufend !== []) {
                // Auffüllen bis zur Grenze
                while ($warteschlange !== [] && count($laufend) < $gleichzeitig) {
                    $schluessel = array_key_first($warteschlange);
                    $befehl = $warteschlange[$schluessel];
                    unset($warteschlange[$schluessel]);
                    $prozess = new Process($befehl, null, $umgebung === [] ? null : $umgebung);
                    $prozess->setTimeout($zeitlimit);
                    try {
                        $prozess->start();
                    } catch (\Throwable $e) {
                        throw new \RuntimeException("{$befehl[0]} lässt sich nicht ausführen.", 0, $e);
                    }
                    $laufend[$schluessel] = [$befehl, $prozess];
                }

                foreach ($laufend as $schluessel => [$befehl, $prozess]) {
                    // checkTimeout() wirft nach Ablauf des Zeitlimits und beendet den Prozess
                    $prozess->checkTimeout();
                    if (! $prozess->isRunning()) {
                        unset($laufend[$schluessel]);
                        $fertig($befehl, $prozess, $schluessel);
                    }
                }
                if ($laufend !== []) {
                    usleep(self::NACHSEHEN_ALLE);
                }
            }
        } finally {
            // Bei einem Fehler keine verwaisten Prozesse zurücklassen
            foreach ($laufend as [, $prozess]) {
                if ($prozess->isRunning()) {
                    $prozess->stop(0);
                }
            }
        }
    }
}

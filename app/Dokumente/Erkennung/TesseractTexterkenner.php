<?php

declare(strict_types=1);

namespace App\Dokumente\Erkennung;

use App\Dokumente\Stapel\Prozesspool;
use Symfony\Component\Process\Process;

/**
 * Tesseract als Programm aufrufen (Argumentliste, nie über die Shell). Läuft ausschließlich lokal:
 * Seitenbilder verlassen den Server nicht (TOMs).
 *
 * Die Sprache ist an die installierten Sprachdaten gebunden (tesseract-ocr-deu im Image), kein
 * fachlicher Wert. Seitenerkennung „automatisch“ (psm 3) kommt mit Spalten und Formularfeldern am
 * besten zurecht.
 *
 * Mehrere Seiten liest sie gleichzeitig in eigenen Prozessen (mehrereLesen, 26.11.2026). Jeder Prozess bekommt
 * OMP_THREAD_LIMIT=1: Tesseract verteilt sonst jede Seite selbst auf alle Kerne, und mehrere solche Prozesse
 * bremsen sich gegenseitig aus. Das gilt auch für eine einzelne Seite: Posteingang, Aufnahmevorschläge und
 * Belegerkennung laufen in getrennten Vorgängen und können zugleich lesen (Messung 22.12.2026 mit vier Kernen:
 * zwei Seiten zugleich über 25 s ohne, 1,4 s mit Grenze; eine Seite allein 2,0 s ohne, 1,4 s mit).
 */
final class TesseractTexterkenner implements MehrfachTexterkenner
{
    private const string SPRACHE = 'deu';

    /** Eine Seite braucht nur wenige Sekunden; das Limit fängt beschädigte Bilder ab */
    private const int ZEITLIMIT = 120;

    /** Ein Kern je Prozess, siehe oben */
    private const array UMGEBUNG = ['OMP_THREAD_LIMIT' => '1'];

    public function lesen(string $bild): string
    {
        $prozess = new Process(self::befehl($bild), env: self::UMGEBUNG);
        $prozess->setTimeout(self::ZEITLIMIT);
        try {
            $prozess->run();
        } catch (\Throwable $e) {
            throw new \RuntimeException('tesseract lässt sich nicht ausführen (ist tesseract-ocr installiert?).', 0, $e);
        }
        if (! $prozess->isSuccessful()) {
            throw new \RuntimeException('Die Texterkennung ist fehlgeschlagen: '.trim($prozess->getErrorOutput()));
        }

        return $prozess->getOutput();
    }

    public function mehrereLesen(array $bilder, int $gleichzeitig, ?callable $fortschritt = null): array
    {
        if ($gleichzeitig <= 1 || count($bilder) <= 1) {
            $texte = [];
            foreach ($bilder as $seite => $bild) {
                $texte[$seite] = $this->lesen($bild);
                if ($fortschritt !== null) {
                    $fortschritt(count($texte), count($bilder), $seite, $texte[$seite]);
                }
            }

            return $texte;
        }

        $texte = [];
        $fehler = null;
        try {
            Prozesspool::ausfuehren(
                array_map(self::befehl(...), $bilder),
                $gleichzeitig,
                self::ZEITLIMIT,
                function (array $befehl, Process $prozess, int|string $seite) use (&$texte, &$fehler, $bilder, $fortschritt): void {
                    if (! $prozess->isSuccessful()) {
                        $fehler ??= new \RuntimeException('Die Texterkennung ist fehlgeschlagen: '.trim($prozess->getErrorOutput()));

                        return;
                    }
                    $texte[(int) $seite] = $prozess->getOutput();
                    if ($fortschritt !== null) {
                        $fortschritt(count($texte), count($bilder), (int) $seite, $texte[(int) $seite]);
                    }
                },
                self::UMGEBUNG,
            );
        } catch (\Symfony\Component\Process\Exception\RuntimeException $e) {
            // Zeitlimit oder Programm fehlt
            throw new \RuntimeException('tesseract lässt sich nicht ausführen (ist tesseract-ocr installiert?).', 0, $e);
        }
        if ($fehler !== null) {
            throw $fehler;
        }
        ksort($texte);

        return $texte;
    }

    /** @return list<string> */
    private static function befehl(string $bild): array
    {
        return ['tesseract', $bild, 'stdout', '-l', self::SPRACHE, '--psm', '3'];
    }
}

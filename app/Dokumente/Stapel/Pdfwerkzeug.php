<?php

declare(strict_types=1);

namespace App\Dokumente\Stapel;

use Symfony\Component\Process\Process;

/**
 * PDF-Seiten zählen, als Bild ausgeben und zu neuen PDFs zusammenstellen, mit den Programmen der
 * Poppler-Werkzeuge (pdfinfo, pdftoppm, pdfseparate, pdfunite, pdfdetach; Paket poppler-utils im Image).
 *
 * Warum Programme statt einer PHP-Bibliothek? Sie sind das, was Linux ohnehin zum Lesen von PDF
 * mitbringt, gut gepflegt und streng getrennt von der Anwendung (eigener Prozess, Zeitlimit).
 * Ein Auszug kopiert die Seiten unverändert: Bilder und Text werden nicht neu berechnet, ein
 * Scan verliert also keine Qualität (und bleibt, was er war, wenn er als PDF/A vorlag).
 *
 * Aufgerufen wird nur mit Argumenten als Liste, nie über eine Shell: Dateinamen sind nie Befehle.
 * Fehlertexte enthalten keinen Dokumentinhalt (AGENTS.md: keine Dokumenttexte in Logs).
 */
class Pdfwerkzeug
{
    /** Sekunden je Programmaufruf; ein Stapel von 200 Seiten in Farbe braucht deutlich weniger */
    private const int ZEITLIMIT = 180;

    public function seitenzahl(string $pdf): int
    {
        $ausgabe = $this->ausfuehren(['pdfinfo', $pdf]);
        if (preg_match('/^Pages:\s+(\d+)\s*$/m', $ausgabe, $treffer) !== 1 || (int) $treffer[1] < 1) {
            throw new \DomainException('Die PDF-Datei hat keine lesbaren Seiten.');
        }

        return (int) $treffer[1];
    }

    /**
     * Alle Seiten als Graustufenbild in den Ordner schreiben.
     *
     * @return array<int, string> Seitennummer (ab 1) → Pfad der PNG-Datei
     */
    public function seitenAlsBilder(string $pdf, string $ordner, int $dpi, int $gleichzeitig = 1): array
    {
        // Passen alle Seiten in die Pixelgrenze, rastert je Abschnitt ein Aufruf; sonst jede Seite mit ihrer eigenen Auflösung
        $masse = $this->seitenmasse($pdf);
        $gekappt = array_filter($masse, fn (array $m): bool => Seitengroesse::dpi($m[0], $m[1], $dpi) < $dpi);
        $befehle = [];
        if ($gekappt === []) {
            // Gleich große Abschnitte für die Prozesse (26.11.2026): pdftoppm nutzt nur einen
            // Kern; mehrere Aufrufe mit -f/-l rastern einen Stapel auf mehreren Kernen. Jeder Aufruf öffnet die PDF
            // einmal, also wenige große Abschnitte statt einer Seite je Aufruf.
            $zahl = count($masse);
            $je = (int) ceil($zahl / max(1, min($gleichzeitig, $zahl)));
            for ($von = 1; $von <= $zahl; $von += $je) {
                $befehle[] = ['pdftoppm', '-r', (string) $dpi, '-f', (string) $von, '-l', (string) min($zahl, $von + $je - 1), '-gray', '-png', $pdf, $ordner.'/seite'];
            }
        } else {
            foreach ($masse as $seite => [$breite, $hoehe]) {
                $befehle[] = ['pdftoppm', '-r', (string) Seitengroesse::dpi($breite, $hoehe, $dpi), '-f', (string) $seite, '-l', (string) $seite, '-gray', '-png', '-singlefile', $pdf, $ordner.'/seite-'.$seite];
            }
        }
        $this->gleichzeitigAusfuehren($befehle, $gleichzeitig);

        return $this->bilderIn($ordner);
    }

    /**
     * Seitenmaße aus pdfinfo, ohne die Seiten zu rastern.
     *
     * @return array<int, array{0: float, 1: float}> Seite (ab 1) => [Breite, Höhe] in PDF-Punkten (1/72 Zoll)
     */
    public function seitenmasse(string $pdf): array
    {
        $ausgabe = $this->ausfuehren(['pdfinfo', '-f', '1', '-l', (string) PHP_INT_MAX, $pdf]);
        preg_match_all('/^Page\s+(\d+)\s+size:\s+([\d.]+)\s+x\s+([\d.]+)\s+pts/m', $ausgabe, $treffer, PREG_SET_ORDER);
        $masse = [];
        foreach ($treffer as $t) {
            $masse[(int) $t[1]] = [(float) $t[2], (float) $t[3]];
        }
        if ($masse === []) {
            throw new \DomainException('Die PDF-Datei hat keine lesbaren Seiten.');
        }

        return $masse;
    }

    /**
     * Vor der Erkennung: Seiten über Seitengroesse::MAX_SEITE_CM mit klarer Meldung ablehnen (UebergrosseSeite).
     * Die Vorschau prüft das nicht; sie rastert nur gröber.
     */
    public function seitenPruefen(string $pdf): void
    {
        Seitengroesse::seitenPruefen($this->seitenmasse($pdf));
    }

    /**
     * Vorschaubild einer Seite als JPEG-Bytes, die längere Kante genau $kante Bildpunkte, unabhängig von den Seitenmaßen.
     *
     * Für die Kacheln in „Eingang bearbeiten“ (Fachkonzept 11.7): Eine Rasterung nach dpi wird bei Scans mit
     * übergroßen Seitenmaßen (72 ppi) riesig. Ein 23-seitiger Scan lieferte so je Kachel 1489 × 2105 Bildpunkte als
     * PNG mit rund 650 KB; auf dem Smartphone erschienen die Seiten erst nach und nach (26.11.2026). JPEG,
     * weil Scans Fotos sind und als PNG ein Mehrfaches wiegen.
     */
    public function vorschauAlsJpeg(string $pdf, int $seite, int $kante, string $arbeitsordner): string
    {
        $this->ausfuehren(['pdftoppm', '-scale-to', (string) $kante, '-f', (string) $seite, '-l', (string) $seite,
            '-jpeg', '-jpegopt', 'quality=80', '-singlefile', $pdf, $arbeitsordner.'/vorschau']);
        $inhalt = file_get_contents($arbeitsordner.'/vorschau.jpg');
        if ($inhalt === false || $inhalt === '') {
            throw new \RuntimeException('Die Seite lässt sich nicht darstellen.');
        }

        return $inhalt;
    }

    /**
     * Eine einzelne Seite als PNG-Bytes, z. B. für die Erkennung. Die Auflösung sinkt, wenn die Seite
     * sonst mehr als Seitengroesse::MAX_KANTE Bildpunkte hätte.
     */
    public function seiteAlsPng(string $pdf, int $seite, int $dpi, string $arbeitsordner): string
    {
        $masse = $this->seitenmasse($pdf)[$seite] ?? null;
        if ($masse !== null) {
            $dpi = Seitengroesse::dpi($masse[0], $masse[1], $dpi);
        }
        $this->ausfuehren(['pdftoppm', '-r', (string) $dpi, '-f', (string) $seite, '-l', (string) $seite, '-png', '-singlefile', $pdf, $arbeitsordner.'/vorschau']);
        $inhalt = file_get_contents($arbeitsordner.'/vorschau.png');
        if ($inhalt === false || $inhalt === '') {
            throw new \RuntimeException('Die Seite lässt sich nicht darstellen.');
        }

        return $inhalt;
    }

    /**
     * Die genannten Seiten (Nummern ab 1, in dieser Reihenfolge) als neue PDF-Datei schreiben.
     *
     * @param  list<int>  $seiten
     */
    public function auszug(string $pdf, array $seiten, string $ziel, string $arbeitsordner): void
    {
        if ($seiten === []) {
            throw new \InvalidArgumentException('Ein Auszug braucht mindestens eine Seite.');
        }

        $einzeln = [];
        foreach ($seiten as $seite) {
            $datei = "{$arbeitsordner}/auszug-{$seite}.pdf";
            $this->ausfuehren(['pdfseparate', '-f', (string) $seite, '-l', (string) $seite, $pdf, $arbeitsordner.'/auszug-%d.pdf']);
            $einzeln[] = $datei;
        }

        if (count($einzeln) === 1) {
            if (! copy($einzeln[0], $ziel)) {
                throw new \RuntimeException('Der Auszug lässt sich nicht schreiben.');
            }

            return;
        }
        $this->ausfuehren(['pdfunite', ...$einzeln, $ziel]);
    }

    /**
     * Die eingebettete Rechnungsdatei einer ZUGFeRD- bzw. Factur-X-PDF (10.6.1 Stufe 1), mit pdfdetach. Bevorzugt die
     * Namen, die die Standards vorschreiben; sonst die erste XML-Anlage. Ohne Anlage null.
     */
    public function eingebetteteRechnung(string $pdf, string $arbeitsordner): ?string
    {
        $namen = [];
        foreach (explode("\n", $this->ausfuehren(['pdfdetach', '-list', $pdf])) as $zeile) {
            if (preg_match('/^(\d+):\s+(.+)$/', trim($zeile), $t) === 1) {
                $namen[(int) $t[1]] = trim($t[2]);
            }
        }
        $nummer = null;
        foreach ($namen as $i => $name) {
            if (in_array(strtolower($name), ['factur-x.xml', 'zugferd-invoice.xml', 'xrechnung.xml'], true)) {
                $nummer = $i;
                break;
            }
            if ($nummer === null && str_ends_with(strtolower($name), '.xml')) {
                $nummer = $i;
            }
        }
        if ($nummer === null) {
            return null;
        }
        $ziel = $arbeitsordner.'/eingebettet.xml';
        $this->ausfuehren(['pdfdetach', '-save', (string) $nummer, '-o', $ziel, $pdf]);
        $inhalt = @file_get_contents($ziel);

        return $inhalt === false || $inhalt === '' ? null : $inhalt;
    }

    /**
     * Befehle mit höchstens $gleichzeitig Prozessen auf einmal ausführen (eigener Prozess je Befehl, Zeitlimit je Befehl).
     * Scheitert einer, warten die übrigen noch zu Ende, dann kommt die Meldung des ersten Fehlers.
     *
     * @param  list<list<string>>  $befehle
     */
    private function gleichzeitigAusfuehren(array $befehle, int $gleichzeitig): void
    {
        if ($gleichzeitig <= 1 || count($befehle) <= 1) {
            foreach ($befehle as $befehl) {
                $this->ausfuehren($befehl);
            }

            return;
        }
        $fehler = null;
        Prozesspool::ausfuehren(
            $befehle,
            $gleichzeitig,
            self::ZEITLIMIT,
            function (array $befehl, Process $prozess) use (&$fehler): void {
                if (! $prozess->isSuccessful() && $fehler === null) {
                    $fehler = new \RuntimeException("{$befehl[0]} konnte die Datei nicht verarbeiten (Exit-Code {$prozess->getExitCode()}).");
                }
            },
        );
        if ($fehler !== null) {
            throw $fehler;
        }
    }

    /** @return array<int, string> */
    private function bilderIn(string $ordner): array
    {
        $bilder = [];
        // pdftoppm füllt die Seitennummer je nach Seitenzahl mit Nullen auf (seite-01.png); (int) liest beides
        foreach (glob($ordner.'/seite-*.png') ?: [] as $pfad) {
            if (preg_match('/seite-(\d+)\.png$/', $pfad, $treffer) === 1) {
                $bilder[(int) $treffer[1]] = $pfad;
            }
        }
        ksort($bilder);

        return $bilder;
    }

    /** @param  list<string>  $befehl */
    private function ausfuehren(array $befehl): string
    {
        $prozess = new Process($befehl);
        $prozess->setTimeout(self::ZEITLIMIT);
        try {
            $prozess->run();
        } catch (\Throwable $e) {
            throw new \RuntimeException("{$befehl[0]} lässt sich nicht ausführen (ist poppler-utils installiert?).", 0, $e);
        }
        if (! $prozess->isSuccessful()) {
            throw new \RuntimeException("{$befehl[0]} konnte die Datei nicht verarbeiten (Exit-Code {$prozess->getExitCode()}).");
        }

        return $prozess->getOutput();
    }
}

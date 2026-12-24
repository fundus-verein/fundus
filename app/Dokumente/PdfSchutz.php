<?php

declare(strict_types=1);

namespace App\Dokumente;

use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * Geschützte PDF-Dateien (Fachkonzept 11.7, 21.11.2026): Banken, Behörden und manche Scanner schicken PDFs
 * mit Kennwort. Mit einem Öffnungskennwort kann Fundus die Datei weder anzeigen noch als Stapel aufteilen noch
 * durchsuchen. Darum entfernt Fundus den Schutz beim Ablegen: Version 1 bleibt die Datei, wie sie ankam (GoBD),
 * Version 2 ist dieselbe Datei ohne Kennwort.
 *
 *   - nur Rechteschutz (Drucken/Kopieren gesperrt, Öffnen ohne Kennwort): Schutz wird ohne Kennwort entfernt;
 *   - Öffnungskennwort: Fundus probiert die Kennwörter aus FUNDUS_PDF_KENNWOERTER (.env); passt keins, steht das
 *     Dokument mit „Kennwort nötig“ im Posteingang, und wer es kennt, gibt es einmal ein. Gespeichert wird es nie.
 *
 * Mit qpdf (Paket im Image): Es schreibt die Datei ohne Schutz, ohne Inhalt neu zu berechnen. Das Kennwort geht
 * über die Standardeingabe, nicht über die Befehlszeile, damit es in keiner Prozessliste steht.
 */
class PdfSchutz
{
    public const string OFFEN = 'offen';

    /** verschlüsselt, aber ohne Öffnungskennwort lesbar (nur Rechte gesperrt) */
    public const string RECHTE = 'rechte';

    /** Öffnungskennwort nötig */
    public const string KENNWORT = 'kennwort';

    private const int ZEITLIMIT = 120;

    /** Ausgabe von qpdf beim letzten Fehlschlag (ohne Kennwort), für Log und Tests */
    public ?string $letzterFehler = null;

    public function zustand(string $pdf): string
    {
        // Rückgabewerte von qpdf --requires-password: 0 = Kennwort nötig, 2 = nicht verschlüsselt, 3 = ohne Kennwort lesbar
        $code = $this->mitPdfDateien($pdf, function (string $ein): int {
            $prozess = new Process(['qpdf', '--requires-password', $ein], timeout: self::ZEITLIMIT);
            $prozess->run();
            $this->letzterFehler = 'requires-password '.$prozess->getExitCode().': '.trim($prozess->getErrorOutput());

            return (int) $prozess->getExitCode();
        });

        return match ($code) {
            0 => self::KENNWORT,
            3 => self::RECHTE,
            2 => self::OFFEN,
            default => throw new \DomainException('Die PDF-Datei lässt sich nicht lesen.'),
        };
    }

    /**
     * Schutz entfernen und als neue Datei schreiben. Ohne Kennwort für Dateien mit reinem Rechteschutz.
     *
     * @return bool false, wenn das Kennwort nicht passt
     */
    public function entfernen(string $pdf, ?string $kennwort, string $ziel): bool
    {
        $geschrieben = $this->mitPdfDateien($pdf, function (string $ein, string $aus) use ($kennwort, $ziel): bool {
            // Das Kennwort geht über die Standardeingabe, nie über die Befehlszeile (Prozessliste)
            $prozess = new Process(['qpdf', '--password-file=-', '--decrypt', $ein, $aus], timeout: self::ZEITLIMIT);
            $prozess->setInput($kennwort ?? '');
            $prozess->run();

            // 0 = in Ordnung, 3 = mit Warnungen geschrieben (bei alten Scannern häufig, die Datei ist trotzdem gut)
            if (! in_array($prozess->getExitCode(), [0, 3], true) || ! is_file($aus) || filesize($aus) === 0) {
                $this->letzterFehler = 'decrypt '.$prozess->getExitCode().': '.trim($prozess->getErrorOutput());
                Log::info('PDF-Schutz nicht entfernt: '.$this->letzterFehler);

                return false;
            }

            return copy($aus, $ziel);
        });
        if (! $geschrieben) {
            return false;
        }
        try {
            return $this->zustand($ziel) === self::OFFEN;
        } catch (\DomainException) {
            return false;
        }
    }

    /**
     * qpdf arbeitet in einem eigenen Ordner nur mit Dateien „ein.pdf“ und „aus.pdf“: Ubuntu schränkt qpdf per
     * AppArmor auf Dateien mit der Endung .pdf ein (CI 21.11.2026), und Fundus' Arbeitsdateien haben keine.
     *
     * @template T
     *
     * @param  callable(string, string): T  $arbeit
     * @return T
     */
    private function mitPdfDateien(string $pdf, callable $arbeit): mixed
    {
        $ordner = sys_get_temp_dir().'/fundus-pdf-'.bin2hex(random_bytes(6));
        if (! mkdir($ordner, 0700) || ! copy($pdf, $ordner.'/ein.pdf')) {
            throw new \DomainException('Die PDF-Datei lässt sich nicht lesen.');
        }
        try {
            return $arbeit($ordner.'/ein.pdf', $ordner.'/aus.pdf');
        } finally {
            @unlink($ordner.'/ein.pdf');
            @unlink($ordner.'/aus.pdf');
            @rmdir($ordner);
        }
    }

    /**
     * Mit den Kennwörtern aus der .env (und ohne) versuchen.
     *
     * @return bool ob es geklappt hat
     */
    public function automatischEntfernen(string $pdf, string $ziel): bool
    {
        foreach ([null, ...$this->kennwoerter()] as $kennwort) {
            if ($this->entfernen($pdf, $kennwort, $ziel)) {
                return true;
            }
        }

        return false;
    }

    /** @return list<string> */
    private function kennwoerter(): array
    {
        $liste = config('ablage.pdf_kennwoerter');

        return is_string($liste) ? array_values(array_filter(preg_split('/\s+/', trim($liste)) ?: [], fn (string $k): bool => $k !== '')) : [];
    }
}

<?php

declare(strict_types=1);

namespace App\Kommunikation;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;

/**
 * Aufruf des Satzprogramms Typst (E-14). Jeder Lauf bekommt einen eigenen Ordner mit einer Kopie der
 * Vorlagen aus resources/typst und den Daten als daten.json; Typst liest nur dort (--root). Schriften: die Hausschrift
 * Inter aus resources/schriften/inter (13.12.2026) und Typsts eingebaute (DejaVu Sans Mono für Prüfwerte), nie
 * die des Systems, damit jedes PDF auf jedem Rechner gleich aussieht. Ergebnis ist ein PDF/A-2b, außer bei $pdfA = false: Briefe mit PDF-Anlagen
 * (Fachkonzept 11.5) übernehmen deren Seiten als Vektorgrafik, und das lässt Typst in PDF/A nicht zu. Ein
 * Briefstapel ist eine Druckdatei; der Nachweis, was jemand bekommen hat, ist die Nachricht mit ihren Anlagen.
 */
final class Typst
{
    /**
     * @param  string  $hauptdatei  z. B. „briefstapel.typ“ oder „brief.typ“
     * @param  array<string, mixed>  $daten
     * @param  array<string, string>  $dateien  weitere Dateien für den Lauf (Name → Inhalt), z. B. das Logo
     * @param  bool  $pdfA  als PDF/A-2b setzen (Standard); nur Briefe mit PDF-Anlagen setzen ohne
     */
    public static function pdf(string $hauptdatei, array $daten, array $dateien = [], bool $pdfA = true, string $standard = 'a-2b'): string
    {
        $ordner = storage_path('app/satz/'.bin2hex(random_bytes(8)));
        File::ensureDirectoryExists($ordner);
        try {
            File::copyDirectory(resource_path('typst'), $ordner);
            foreach ($dateien as $name => $inhalt) {
                File::put($ordner.'/'.basename($name), $inhalt);
            }
            File::put($ordner.'/daten.json', json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
            $lauf = Process::path($ordner)->timeout((int) config('services.typst.zeitgrenze'))->run([
                (string) config('services.typst.programm'), 'compile', '--root', $ordner, '--ignore-system-fonts', '--font-path', self::schriften(),
                ...($pdfA ? ['--pdf-standard', $standard] : []), $hauptdatei, 'ergebnis.pdf',
            ]);
            if (! $lauf->successful() || ! File::exists($ordner.'/ergebnis.pdf')) {
                throw new \RuntimeException('Typst konnte das PDF nicht setzen: '.trim($lauf->errorOutput() ?: $lauf->output()));
            }

            return File::get($ordner.'/ergebnis.pdf');
        } finally {
            File::deleteDirectory($ordner);
        }
    }

    /** Ordner der Hausschrift (resources/schriften/inter/LIESMICH.md); liegt bewusst nicht in resources/typst, das jeder Lauf kopiert */
    public static function schriften(): string
    {
        return resource_path('schriften/inter');
    }
}

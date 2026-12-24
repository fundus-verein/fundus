<?php

declare(strict_types=1);

namespace App\Betrieb;

/**
 * Der Ordner ./import auf dem Server ist im Container unter storage/import eingebunden, damit
 * Exportdateien (Altdaten, Kassenbuch-Tabelle) ohne Umweg über `docker compose cp` ankommen und
 * Prüflisten dort wieder abgelegt werden können (docs/technik/altdatenimport.md).
 */
final class Importordner
{
    public function __construct(private readonly string $ordner) {}

    public static function standard(): self
    {
        return new self(storage_path('import'));
    }

    /**
     * Absolute Pfade und Dateien, die so schon existieren (relativ zum Arbeitsordner), bleiben
     * unverändert; sonst wird der Name im Importordner gesucht.
     */
    public function eingabe(string $pfad): string
    {
        if (str_starts_with($pfad, '/') || is_file($pfad)) {
            return $pfad;
        }

        return rtrim($this->ordner, '/').'/'.$pfad;
    }

    /** Relative Ausgabedateien (Prüfliste) kommen in den Importordner, absolute bleiben. */
    public function ausgabe(string $pfad): string
    {
        return str_starts_with($pfad, '/') ? $pfad : rtrim($this->ordner, '/').'/'.$pfad;
    }

    /** Ausweichziel, wenn der Importordner nicht beschreibbar ist (rootless Docker). */
    public function ausweichAusgabe(string $pfad): string
    {
        return storage_path('app/'.basename($pfad));
    }
}

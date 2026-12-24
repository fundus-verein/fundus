<?php

declare(strict_types=1);

namespace App\Ablage;

/**
 * Ablageziel als Ordner im Dateisystem, z. B. eine auf dem Server eingehängte Freigabe (bind mount in
 * compose.override.yaml) oder in Tests ein Arbeitsordner. Gleiche Regeln wie rclone: nie überschreiben.
 * Fehlt der Ordner, gilt das Ziel als nicht erreichbar, damit bei einer ausgehängten Freigabe nichts auf die
 * Platte des Servers geschrieben wird.
 */
final class OrdnerTreiber implements Ablagetreiber
{
    public function __construct(private readonly string $wurzel) {}

    public function existiert(string $pfad): bool
    {
        return file_exists($this->voll($pfad));
    }

    public function schreiben(string $lokal, string $pfad): void
    {
        $ziel = $this->voll($pfad);
        if (file_exists($ziel)) {
            if (hash_file('sha256', $ziel) === hash_file('sha256', $lokal)) {
                return;   // derselbe Inhalt liegt schon da (wie rclone --immutable)
            }
            throw new AblageNichtErreichbar('Die Datei gibt es auf dem Ziel schon mit anderem Inhalt; sie wird nicht überschrieben.');
        }
        if (! is_dir(dirname($ziel)) && ! mkdir(dirname($ziel), 0770, true) && ! is_dir(dirname($ziel))) {
            throw new AblageNichtErreichbar('Der Ordner auf dem Ziel lässt sich nicht anlegen.');
        }
        if (! copy($lokal, $ziel)) {
            throw new AblageNichtErreichbar('Die Datei lässt sich auf dem Ziel nicht schreiben.');
        }
    }

    public function auflisten(): array
    {
        $this->wurzelPruefen();
        $dateien = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->wurzel, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $datei) {
            if ($datei instanceof \SplFileInfo && $datei->isFile()) {
                $dateien[] = ['pfad' => ltrim(substr($datei->getPathname(), strlen(rtrim($this->wurzel, '/'))), '/'), 'groesse' => (int) $datei->getSize()];
            }
        }
        usort($dateien, fn (array $a, array $b): int => strcmp($a['pfad'], $b['pfad']));

        return $dateien;
    }

    public function holen(string $pfad, string $lokal): void
    {
        if (! copy($this->voll($pfad), $lokal)) {
            throw new AblageNichtErreichbar('Die Datei lässt sich nicht vom Ziel holen.');
        }
    }

    public function loeschen(string $pfad): void
    {
        if (! unlink($this->voll($pfad))) {
            throw new AblageNichtErreichbar('Die Datei lässt sich auf dem Ziel nicht löschen.');
        }
    }

    private function voll(string $pfad): string
    {
        Ablageplan::pfadPruefen($pfad);
        $this->wurzelPruefen();

        return rtrim($this->wurzel, '/').'/'.$pfad;
    }

    private function wurzelPruefen(): void
    {
        if (! is_dir($this->wurzel)) {
            throw new AblageNichtErreichbar('Der Ordner des Ablageziels fehlt (Freigabe nicht eingehängt?).');
        }
    }
}

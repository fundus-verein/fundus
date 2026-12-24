<?php

declare(strict_types=1);

namespace App\Ablage;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Ablageziel über rclone (Fachkonzept 18.5, docs/technik/ablage.md): Nextcloud per WebDAV, aber genauso SMB,
 * SFTP oder S3. Das Remote steht nur in Umgebungsvariablen (RCLONE_CONFIG_<NAME>_TYPE, _URL, _USER, _PASS …),
 * eine Konfigurationsdatei gibt es nicht (`--config ""`): Der Container ist schreibgeschützt, und die Zugangsdaten
 * stehen so an einer Stelle, der .env.
 *
 * Warum rclone statt einer PHP-Bibliothek? Ein Programm für alle Speicherarten, mit Wiederholungen und sauberen
 * Fehlercodes; es läuft als eigener Prozess mit Zeitlimit. Aufgerufen wird mit Argumentliste, nie über eine Shell.
 * `--immutable` verweigert das Überschreiben einer vorhandenen Datei auch dann, wenn das Ziel es erlauben würde.
 */
final class RcloneTreiber implements Ablagetreiber
{
    /** rclone meldet „nicht gefunden“ mit Code 3 (Ordner) bzw. 4 (Datei) */
    private const array NICHT_GEFUNDEN = [3, 4];

    public function __construct(
        private readonly string $ziel,
        private readonly string $programm = 'rclone',
        private readonly int $zeitlimit = 300,
    ) {
        if (preg_match('/^[A-Za-z0-9_-]+:/', $ziel) !== 1) {
            throw new \InvalidArgumentException('Ein rclone-Ziel hat die Form „remote:ordner“.');
        }
    }

    public function existiert(string $pfad): bool
    {
        $prozess = $this->starten(['lsjson', '--stat', $this->voll($pfad)]);
        if ($prozess->isSuccessful()) {
            return true;
        }
        if (in_array($prozess->getExitCode(), self::NICHT_GEFUNDEN, true)) {
            return false;
        }

        throw $this->fehler($prozess);
    }

    public function schreiben(string $lokal, string $pfad): void
    {
        $prozess = $this->starten(['copyto', '--immutable', $lokal, $this->voll($pfad)]);
        if (! $prozess->isSuccessful()) {
            throw $this->fehler($prozess);
        }
    }

    public function auflisten(): array
    {
        $prozess = $this->starten(['lsjson', '-R', '--files-only', '--no-mimetype', '--no-modtime', $this->ziel]);
        if (in_array($prozess->getExitCode(), self::NICHT_GEFUNDEN, true)) {
            return [];   // Ordner gibt es (noch) nicht: nichts zu holen
        }
        if (! $prozess->isSuccessful()) {
            throw $this->fehler($prozess);
        }
        $eintraege = json_decode($prozess->getOutput(), true);
        if (! is_array($eintraege)) {
            throw new AblageNichtErreichbar('rclone hat keine lesbare Liste geliefert.');
        }

        $dateien = [];
        foreach ($eintraege as $eintrag) {
            if (is_array($eintrag) && is_string($eintrag['Path'] ?? null)) {
                $dateien[] = ['pfad' => $eintrag['Path'], 'groesse' => (int) ($eintrag['Size'] ?? 0)];
            }
        }

        return $dateien;
    }

    public function holen(string $pfad, string $lokal): void
    {
        $prozess = $this->starten(['copyto', $this->voll($pfad), $lokal]);
        if (! $prozess->isSuccessful()) {
            throw $this->fehler($prozess);
        }
    }

    public function loeschen(string $pfad): void
    {
        $prozess = $this->starten(['deletefile', $this->voll($pfad)]);
        if (! $prozess->isSuccessful()) {
            throw $this->fehler($prozess);
        }
    }

    private function voll(string $pfad): string
    {
        Ablageplan::pfadPruefen($pfad);

        return rtrim($this->ziel, '/').'/'.$pfad;
    }

    /** @param  list<string>  $argumente */
    private function starten(array $argumente): Process
    {
        $prozess = new Process(
            [$this->programm, '--config', '', '--cache-dir', sys_get_temp_dir().'/rclone',
                '--retries', '2', '--low-level-retries', '3', '--contimeout', '15s', '--timeout', '60s', ...$argumente],
            timeout: $this->zeitlimit,
        );
        try {
            $prozess->run();
        } catch (ProcessTimedOutException) {
            throw new AblageNichtErreichbar('Das Ablageziel hat nicht rechtzeitig geantwortet.');
        } catch (RuntimeException $e) {
            throw new AblageNichtErreichbar('rclone lässt sich nicht starten: '.$e->getMessage());
        }

        return $prozess;
    }

    /**
     * Fehlermeldung für ablage_lauf: ohne Dateipfade, denn darin stehen Namen, und das Betriebsprotokoll wird nicht
     * gelöscht. rclone schreibt keine Kennwörter; von Adressen bleibt nur der Rechner.
     */
    private function fehler(Process $prozess): AblageNichtErreichbar
    {
        $zeilen = array_values(array_filter(array_map('trim', explode("\n", $prozess->getErrorOutput())), fn (string $z): bool => $z !== ''));
        $letzte = $zeilen === [] ? 'ohne Meldung' : (string) preg_replace('/^\d{4}\/\d{2}\/\d{2} \d{2}:\d{2}:\d{2} /', '', end($zeilen));
        $letzte = (string) preg_replace(['/"[^"]*"/', '/(https?:\/\/[^\/\s"]+)[^\s"]*/'], ['„…“', '$1/…'], $letzte);

        return new AblageNichtErreichbar(mb_substr('rclone (Code '.$prozess->getExitCode().'): '.$letzte, 0, 500));
    }
}

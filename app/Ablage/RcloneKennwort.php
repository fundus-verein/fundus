<?php

declare(strict_types=1);

namespace App\Ablage;

use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Das Kennwort eines rclone-Remotes steht in der .env verschleiert (`rclone obscure`, docs/technik/ablage.md). Für
 * die Freigabeprüfung (18.5) fragt Fundus die Nextcloud selbst per WebDAV und braucht es dafür im Klartext. Das
 * erledigt rclone selbst (`rclone reveal`), damit das Verfahren nur an einer Stelle steht. Das Ergebnis bleibt im
 * Speicher und wird nirgends geschrieben.
 */
class RcloneKennwort
{
    public function entschleiern(string $verschleiert): string
    {
        $prozess = new Process([(string) config('ablage.rclone', 'rclone'), '--config', '', 'reveal', $verschleiert], timeout: 30);
        try {
            $prozess->run();
        } catch (ProcessTimedOutException|RuntimeException) {
            throw new AblageNichtErreichbar('rclone lässt sich nicht starten.');
        }
        $klartext = rtrim($prozess->getOutput(), "\r\n");
        if (! $prozess->isSuccessful() || $klartext === '') {
            // Keine Ausgabe von rclone weitergeben: Sie könnte Teile des Kennworts enthalten
            throw new AblageNichtErreichbar('Das Kennwort lässt sich nicht entschleiern.');
        }

        return $klartext;
    }
}

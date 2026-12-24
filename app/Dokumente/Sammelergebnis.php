<?php

declare(strict_types=1);

namespace App\Dokumente;

/** Was beim Ablegen mehrerer Dateien geschehen ist (Sammelablage), für die Meldung danach */
final class Sammelergebnis
{
    /** @var list<int> IDs der neuen Dokumente */
    public array $angelegt = [];

    /** @var array<string, list<int>> Datei => Dokumente, die schon dieselbe Datei haben (trotzdem abgelegt) */
    public array $doppelt = [];

    /** @var array<string, string> Datei => Grund, warum sie nicht abgelegt wurde */
    public array $uebersprungen = [];

    /** Kurzer Text für die Meldung: wie viele abgelegt, was doppelt, was übersprungen (höchstens zehn Zeilen je Liste) */
    public function bericht(): string
    {
        $zeilen = [];
        if ($this->doppelt !== []) {
            $zeilen[] = 'Schon vorhanden, trotzdem abgelegt:';
            foreach (array_slice($this->doppelt, 0, 10, true) as $datei => $ids) {
                $zeilen[] = '• '.$datei.' (wie Nr. '.implode(', ', $ids).')';
            }
            if (count($this->doppelt) > 10) {
                $zeilen[] = '• … und '.(count($this->doppelt) - 10).' weitere';
            }
        }
        if ($this->uebersprungen !== []) {
            $zeilen[] = 'Nicht abgelegt:';
            foreach (array_slice($this->uebersprungen, 0, 10, true) as $datei => $grund) {
                $zeilen[] = '• '.$datei.': '.$grund;
            }
            if (count($this->uebersprungen) > 10) {
                $zeilen[] = '• … und '.(count($this->uebersprungen) - 10).' weitere';
            }
        }

        return implode("\n", $zeilen);
    }

    public function titel(): string
    {
        $zahl = count($this->angelegt);

        return match (true) {
            $zahl === 0 => 'Nichts abgelegt',
            $zahl === 1 => '1 Dokument abgelegt',
            default => $zahl.' Dokumente abgelegt',
        };
    }
}

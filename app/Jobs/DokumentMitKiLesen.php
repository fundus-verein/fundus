<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Dokumente\Eingang\KiAuftraege;
use App\Dokumente\Eingang\KiAuslesen;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\MaxAttemptsExceededException;

/**
 * „Mit KI auslesen“ für ein Dokument im Hintergrund (Fachkonzept 11.9, 23.11.2026). Im Hintergrund, weil ein
 * lokales Sprachmodell je Dokument eine Minute und mehr braucht und nur aus dem Dienst „hintergrund“ erreichbar ist.
 * Fehler stehen danach am Vorschlag wie beim Zeitplan, der es später noch einmal versucht; hier kein eigener
 * Wiederholungslauf.
 *
 * Den Stand hält der Auftrag in ki_auftrag (wartet → läuft → fertig/fehler/nichts), damit die Dokumentliste ihn zeigt
 * (23.11.2026). Stürzt der Prozess ab (z. B. Speicher), meldet Laravel den Auftrag beim nächsten Abholen als
 * „attempted too many times“; failed() schreibt dann eine verständliche Meldung an den Auftrag.
 */
final class DokumentMitKiLesen implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    /** @param  int|null  $auftragId  null bei Aufträgen, die vor ki_auftrag in die Warteschlange kamen */
    public function __construct(public readonly int $dokumentId, public readonly ?int $auftragId = null) {}

    public function handle(KiAuslesen $ki, KiAuftraege $auftraege): void
    {
        if ($this->auftragId === null) {
            $ki->lesen($this->dokumentId);

            return;
        }
        $auftraege->beginnen($this->auftragId);
        try {
            $was = $ki->lesen($this->dokumentId, $this->auftragId);
        } catch (\Throwable $e) {
            $auftraege->abschliessen($this->auftragId, 'fehler', $e->getMessage());
            throw $e;
        }
        $auftraege->abschliessen($this->auftragId, $was === null ? 'nichts' : 'fertig');
    }

    public function failed(?\Throwable $fehler): void
    {
        if ($this->auftragId !== null) {
            app(KiAuftraege::class)->abschliessen($this->auftragId, 'fehler',
                $fehler instanceof MaxAttemptsExceededException || $fehler === null ? KiAuftraege::ABBRUCH : $fehler->getMessage());
        }
    }
}

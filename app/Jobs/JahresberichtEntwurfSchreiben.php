<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Berichte\Jahresberichte;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * KI-Entwurf des Jahresberichts im Hintergrund schreiben (Fachkonzept 10.14, 11.9). Im Hintergrund, weil ein
 * Sprachmodell dafür Sekunden (Mistral) bis Minuten (lokales Modell auf der CPU) braucht und das lokale Modell nur
 * aus dem Dienst „hintergrund“ erreichbar ist. Fehler stehen danach als Meldung am Jahresbericht; ein zweiter
 * Versuch ist ein neuer Knopfdruck, kein automatischer Wiederholungslauf (kostet sonst Kontingent).
 */
final class JahresberichtEntwurfSchreiben implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    /** Ein lokales Modell kann lange brauchen; die Zeitgrenze der Anfrage selbst steht in config/services.php */
    public int $timeout = 900;

    public function __construct(public readonly int $jahr) {}

    public function handle(Jahresberichte $jahresberichte): void
    {
        $jahresberichte->kiSchreiben($this->jahr, now()->toDateString());
    }
}

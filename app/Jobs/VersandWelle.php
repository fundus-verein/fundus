<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Kommunikation\Versand;
use App\Vereinsparameter\Vereinsparameter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Eine Versandwelle in der Warteschlange (Fachkonzept 11.3). Stehen danach noch E-Mails aus, plant
 * sie die nächste Welle nach der Pause aus dem Vereinsparameter. Höchstens eine Welle wartet zugleich
 * (eindeutig bis zum Start), damit mehrere Freigaben nicht mehrere Ketten anstoßen.
 *
 * Die Sperre gilt nur bis zum Start und höchstens eine Stunde ($uniqueFor): Eine wartende Welle verzögert
 * neue Nachrichten also höchstens um die Pause. Verzögert wird die Welle nur um diese Pause, nie bis zu
 * einem späteren Versandtag (siehe Aussendungen::freigeben). Als Netz stößt der Zeitplan regelmäßig an,
 * falls eine Welle verloren geht (routes/console.php).
 */
final class VersandWelle implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Ein Fehler der Welle selbst (nicht einer E-Mail) wird nicht wiederholt; spätestens der Zeitplan stößt neu an */
    public int $tries = 1;

    /** Länger als jede Pause zwischen zwei Wellen; danach verfällt eine verwaiste Sperre */
    public int $uniqueFor = 3600;

    public function handle(Versand $versand, Vereinsparameter $parameter): void
    {
        $versand->welle();
        if ($versand->stehtAus()) {
            self::dispatch()->delay(now()->addMinutes((int) $parameter->wert('kommunikation.versand_pause_minuten', now()->toDateString())));
        }
    }
}

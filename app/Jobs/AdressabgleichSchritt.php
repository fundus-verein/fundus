<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Adressen\Massenabgleich;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Ein Schritt des Massenabgleichs im Dienst „hintergrund“ (Fachkonzept 18.7 Nr. 2; 30.11.2026).
 *
 * Bis dahin trieb die Seite den Lauf mit wire:poll an; ohne offenes Fenster stand er still. Jetzt prüft jeder Job
 * einen Schritt und legt, solange etwas offen ist, den nächsten in die Warteschlange
 * (Massenabgleich::schritt), wie die Versandwellen. Höchstens ein Schritt wartet zugleich (eindeutig bis zum Start),
 * damit Seite, Zeitplan und Kette sich nicht vervielfachen. Als Netz stößt der Zeitplan einen offenen Lauf an,
 * falls die Kette abreißt (routes/console.php).
 */
final class AdressabgleichSchritt implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Fehler wiederholt nicht die Warteschlange, sondern der Zeitplan, der einen offenen Lauf alle zehn Minuten anstößt */
    public int $tries = 1;

    /** Danach verfällt eine verwaiste Sperre */
    public int $uniqueFor = 900;

    public function handle(Massenabgleich $abgleich): void
    {
        $abgleich->schritt();
    }
}

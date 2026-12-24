<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Postfach\Postfachabruf;
use App\Postfach\Postfachtreiber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Das Vereinspostfach abrufen (Fachkonzept 11.6): alle fünf Minuten, vom Zeitplan (routes/console.php)
 * in die Warteschlange gestellt. Ein Abruf kann länger dauern als der Takt; der Job ist darum einzigartig,
 * damit sich Läufe nicht stapeln. Einen Fehler des Postfachs (Kennwort, Server nicht erreichbar) behandelt
 * der Abruf selbst und hält ihn im Laufprotokoll fest; der Job bleibt dann erfolgreich und wird nicht
 * sinnlos wiederholt, der nächste Takt versucht es neu.
 */
final class PostfachAbrufen implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    /** Länger als ein Abruf je dauern soll; danach gibt Laravel die Einzigartigkeit frei, falls der Worker starb */
    public int $uniqueFor = 900;

    public int $timeout = 600;

    public function handle(Postfachabruf $abruf): void
    {
        if (! self::eingerichtet()) {
            return;
        }
        $abruf->abrufen(app(Postfachtreiber::class), (string) config('postfach.name'));
    }

    /** Ohne POSTFACH_HOST ist die Anbindung aus: kein Abruf und keine Fehlermeldung */
    public static function eingerichtet(): bool
    {
        return is_string(config('postfach.host')) && config('postfach.host') !== '';
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Zugang\Anmeldeprotokoll;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Anmeldeprotokoll nach der Aufbewahrungsfrist löschen (Fachkonzept 17.4, 17.5; Sicherheitsprüfung
 * 19.11.2026, M10). Läuft täglich im Zeitplan.
 */
#[Signature('fundus:anmeldeprotokoll-aufraeumen')]
#[Description('Einträge im Anmeldeprotokoll löschen, deren Aufbewahrungsfrist abgelaufen ist')]
final class AnmeldeprotokollAufraeumen extends Command
{
    public function handle(Anmeldeprotokoll $protokoll): int
    {
        $this->info($protokoll->aufraeumen().' Einträge im Anmeldeprotokoll gelöscht.');

        return self::SUCCESS;
    }
}

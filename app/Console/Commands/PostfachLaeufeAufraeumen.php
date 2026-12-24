<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Postfach\Postfachabruf;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Protokoll der Postfachabrufe nach der Frist löschen (Fachkonzept 11.6, 18.1). Der Abruf läuft alle fünf
 * Minuten; ohne Löschfrist wüchse das Laufprotokoll um rund 105.000 Zeilen im Jahr. Läuft täglich im Zeitplan.
 */
#[Signature('fundus:postfach-laeufe-aufraeumen')]
#[Description('Einträge im Protokoll der Postfachabrufe löschen, deren Aufbewahrungsfrist abgelaufen ist')]
final class PostfachLaeufeAufraeumen extends Command
{
    public function handle(Postfachabruf $abruf): int
    {
        $this->info($abruf->laeufeAufraeumen().' alte Postfachabrufe gelöscht.');

        return self::SUCCESS;
    }
}

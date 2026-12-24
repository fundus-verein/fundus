<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Protokoll\Zugriffe;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Zugriffsprotokoll nach den Aufbewahrungsfristen löschen (Fachkonzept 17.4, 18.1). Läuft täglich im Zeitplan. */
#[Signature('fundus:zugriffsprotokoll-aufraeumen')]
#[Description('Einträge im Zugriffsprotokoll löschen, deren Aufbewahrungsfrist abgelaufen ist')]
final class ZugriffsprotokollAufraeumen extends Command
{
    public function handle(): int
    {
        $this->info(Zugriffe::aufraeumen().' Einträge im Zugriffsprotokoll gelöscht.');

        return self::SUCCESS;
    }
}

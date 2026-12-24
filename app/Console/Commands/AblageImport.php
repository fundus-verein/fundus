<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Ablage\Importordner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Import-Ordner (Fachkonzept 18.5, 11.6): Dateien abholen und in den Posteingang legen. Zeitplan alle 5 Minuten. */
#[Signature('fundus:ablage-import')]
#[Description('Dateien aus dem Import-Ordner der externen Ablage in den Posteingang übernehmen')]
final class AblageImport extends Command
{
    public function handle(Importordner $import): int
    {
        $anzahl = $import->abholen();
        $this->line($anzahl < 0 ? 'Kein Import-Ordner eingerichtet (FUNDUS_ABLAGE_IMPORT).' : "{$anzahl} Dateien übernommen.");

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Vereinsparameter\KatalogAbgleich;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Nach jeder Migration ausführen (./fundus aktualisieren macht das automatisch):
 *     php artisan fundus:katalog-abgleichen
 */
#[Signature('fundus:katalog-abgleichen')]
#[Description('Plattform-Kataloge (Vereinsparameter) in die Datenbank übernehmen')]
final class KatalogAbgleichen extends Command
{
    public function handle(KatalogAbgleich $abgleich): int
    {
        $ergebnis = $abgleich->abgleichen();
        $this->info("Vereinsparameter: {$ergebnis['neu']} neu, {$ergebnis['geaendert']} geändert, {$ergebnis['unveraendert']} unverändert.");

        return self::SUCCESS;
    }
}

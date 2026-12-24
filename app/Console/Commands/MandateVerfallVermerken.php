<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Lastschrift\Mandate;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Vermerkt den Verfall von SEPA-Mandaten nach 36 Monaten ohne Lastschrift (Fachkonzept 8.2).
 *
 *     php artisan fundus:mandate-verfall
 *
 * Bisher setzte erst der nächste Lastschriftlauf „verfallen“; bis dahin zeigten Listen und Partneransicht das Mandat noch
 * als aktiv (30.11.2026). Der Zeitplan ruft das jede Nacht auf (routes/console.php). Der Lastschriftlauf vermerkt
 * weiter selbst, damit er nie mit einem verfallenen Mandat rechnet.
 */
#[Signature('fundus:mandate-verfall')]
#[Description('Verfall von SEPA-Mandaten nach 36 Monaten ohne Lastschrift vermerken')]
final class MandateVerfallVermerken extends Command
{
    public function handle(Mandate $mandate): int
    {
        $referenzen = $mandate->verfallVermerken(now()->toDateString());
        $this->info($referenzen === [] ? 'Kein Mandat verfallen.' : count($referenzen).' Mandat(e) verfallen: '.implode(', ', $referenzen));

        return self::SUCCESS;
    }
}

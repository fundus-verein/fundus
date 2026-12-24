<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Kassenbuch\Startwerte;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Startwerte für das Kassenbuch einspielen, z. B. in der Vorab-Installation vor dem 1.1.2027:
 *     php artisan fundus:kassenbuch-startwerte /pfad/startwerte.json
 *     php artisan fundus:kassenbuch-startwerte --muster      (das mitgelieferte Muster)
 */
#[Signature('fundus:kassenbuch-startwerte {datei? : JSON-Datei mit den Startwerten} {--muster : das mitgelieferte Muster verwenden}')]
#[Description('Geldkonten, Kategorien, Aufteilungsschlüssel und Geschäftsjahr aus einer Datei anlegen')]
final class KassenbuchStartwerte extends Command
{
    public const string MUSTER = 'resources/muster/kassenbuch-startwerte.json';

    public function handle(Startwerte $startwerte): int
    {
        /** @var string|null $datei */
        $datei = $this->option('muster') ? base_path(self::MUSTER) : $this->argument('datei');
        if ($datei === null) {
            $this->error('Bitte eine Datei angeben oder --muster verwenden.');

            return self::FAILURE;
        }
        if (! is_file($datei)) {
            $this->error("Datei {$datei} nicht gefunden.");

            return self::FAILURE;
        }

        /** @var array<string, mixed> $daten */
        $daten = json_decode((string) file_get_contents($datei), true, flags: JSON_THROW_ON_ERROR);

        try {
            foreach ($startwerte->einspielen($daten) as $zeile) {
                $this->line($zeile);
            }
        } catch (\Throwable $fehler) {
            $this->error('Nichts übernommen: '.$fehler->getMessage());

            return self::FAILURE;
        }

        $this->info('Startwerte übernommen.');

        return self::SUCCESS;
    }
}

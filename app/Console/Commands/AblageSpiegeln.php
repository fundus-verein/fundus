<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Ablage\Dokumentspiegel;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/** Dokumentablage (Fachkonzept 18.5): neue Dokumentversionen in die externe Ablage schreiben. Zeitplan alle 15 Minuten. */
#[Signature('fundus:ablage-dokumente')]
#[Description('Neue Dokumentversionen in die externe Ablage (Nextcloud) schreiben')]
final class AblageSpiegeln extends Command
{
    public function handle(Dokumentspiegel $spiegel): int
    {
        $anzahl = $spiegel->spiegeln();
        $this->line($anzahl < 0 ? 'Keine Dokumentablage eingerichtet (FUNDUS_ABLAGE_DOKUMENTE).' : "{$anzahl} Dateien geschrieben.");

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Dokumente\Dokumente;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Seitenzahl für Dokumentversionen von vor dieser Fassung nachtragen (Fachkonzept 11.7, Migration
 * dokumentversion_seitenzahl).
 *
 *     php artisan fundus:seitenzahlen-nachtragen
 *
 * Der Zeitplan ruft das stündlich auf (routes/console.php), je Lauf höchstens 500 Versionen. Nach dem Update holt er
 * den Bestand in wenigen Läufen nach; danach findet er nichts mehr, weil neue Versionen die Zahl beim Ablegen bekommen.
 */
#[Signature('fundus:seitenzahlen-nachtragen')]
#[Description('Seitenzahl für ältere PDFs und Fotos nachtragen')]
final class SeitenzahlenNachtragen extends Command
{
    public function handle(Dokumente $dokumente): int
    {
        $this->info($dokumente->seitenzahlenNachtragen().' Dokumentversion(en) gezählt.');

        return self::SUCCESS;
    }
}

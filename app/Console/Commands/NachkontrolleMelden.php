<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Freigaben\Nachkontrolle;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Meldet neue Vorgänge ohne Zweitfreigabe an den Empfänger der Nachkontrolle (Fachkonzept I64).
 *
 *     php artisan fundus:nachkontrolle-melden
 *
 * Der Zeitplan ruft das alle zehn Minuten auf (routes/console.php); so kommt die Meldung kurz nach dem
 * Vorgang an, ohne dass jeder Dienst selbst Mails verschicken muss.
 */
#[Signature('fundus:nachkontrolle-melden')]
#[Description('Vorgänge ohne Zweitfreigabe an den Empfänger der Nachkontrolle melden')]
final class NachkontrolleMelden extends Command
{
    public function handle(Nachkontrolle $nachkontrolle): int
    {
        $this->info($nachkontrolle->melden().' Vorgang/Vorgänge gemeldet.');

        return self::SUCCESS;
    }
}

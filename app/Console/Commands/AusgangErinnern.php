<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Kommunikation\Ausgang;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Erinnert die Ersteller an Nachrichten, die zu lange unentschieden im Ausgang liegen (Fachkonzept 11.3; 21.11.2026).
 *
 *     php artisan fundus:ausgang-erinnern
 *
 * Der Zeitplan ruft das alle zehn Minuten auf (routes/console.php). Ab wann erinnert wird, sagt der Vereinsparameter
 * kommunikation.ausgang_erinnerung_stunden; an jede Nachricht nur einmal.
 */
#[Signature('fundus:ausgang-erinnern')]
#[Description('Ersteller an Nachrichten erinnern, die zu lange im Ausgang liegen')]
final class AusgangErinnern extends Command
{
    public function handle(Ausgang $ausgang): int
    {
        $this->info('An '.$ausgang->erinnern().' Nachricht(en) im Ausgang erinnert.');

        return self::SUCCESS;
    }
}

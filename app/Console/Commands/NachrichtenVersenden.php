<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\VersandWelle;
use App\Kommunikation\Versand;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Versand von Hand anstoßen, z. B. nach einer Störung des Mail-Servers oder für Einzelnachrichten,
 * deren Versandtag erst jetzt erreicht ist:
 *
 *     php artisan fundus:nachrichten-versenden          eine Welle sofort, weitere über die Warteschlange
 *     php artisan fundus:nachrichten-versenden --nur-anstossen
 */
#[Signature('fundus:nachrichten-versenden {--nur-anstossen : nur die Warteschlange anstoßen}')]
#[Description('Offene E-Mail-Nachrichten in Wellen versenden')]
final class NachrichtenVersenden extends Command
{
    public function handle(Versand $versand): int
    {
        if (! $this->option('nur-anstossen')) {
            $this->info($versand->welle().' E-Mail(s) versendet.');
        }
        if ($versand->stehtAus()) {
            VersandWelle::dispatch();
            $this->line('Weitere E-Mails stehen aus; die nächste Welle ist in der Warteschlange.');
        }

        return self::SUCCESS;
    }
}

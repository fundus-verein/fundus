<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Kommunikation\Zusammenfassungen;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Verschickt die Zusammenfassung „Zu erledigen“ an alle Konten, die gerade dran sind (Fachkonzept 11.3; 24.11.2026).
 *
 *     php artisan fundus:zusammenfassungen-versenden
 *
 * Der Zeitplan ruft das alle zehn Minuten auf (routes/console.php). Wer wann dran ist, sagen die Vereinsparameter
 * kommunikation.zusammenfassung_* und die eigene Wahl auf der Profilseite; je Konto höchstens einmal am Tag.
 */
#[Signature('fundus:zusammenfassungen-versenden')]
#[Description('Zusammenfassung „Zu erledigen“ an die Konten schicken, die gerade dran sind')]
final class ZusammenfassungenVersenden extends Command
{
    public function handle(Zusammenfassungen $zusammenfassungen): int
    {
        $this->info($zusammenfassungen->versenden().' Zusammenfassung(en) verschickt.');

        return self::SUCCESS;
    }
}

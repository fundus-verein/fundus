<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Mitglieder\Aufnahmevorschlaege as Vorschlaege;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Neue Beitrittserklärungen für die Aufnahmemaske auslesen (KI-Vorbelegung, Fachkonzept 11.9, E-15; 21.11.2026:
 * im Hintergrund gleich nach dem Ablegen).
 *
 *     php artisan fundus:aufnahmevorschlaege
 *
 * Der Zeitplan ruft das jede Minute auf (routes/console.php), so liegt der Vorschlag kurz nach dem Ablegen bereit, egal
 * auf welchem Weg die Beitrittserklärung hereinkam (Hochladen, Stapel, Postfach, Import-Ordner). Ohne KI_URL in der
 * .env oder mit ausgeschaltetem Vereinsparameter dokumente.ki_vorbelegung tut der Befehl nichts.
 */
#[Signature('fundus:aufnahmevorschlaege {--anzahl=5 : höchstens so viele Dokumente in einem Lauf}')]
#[Description('Beitrittserklärungen per Sprachmodell für die Aufnahmemaske auslesen')]
final class Aufnahmevorschlaege extends Command
{
    public function handle(Vorschlaege $vorschlaege): int
    {
        $this->info($vorschlaege->abarbeiten(max(1, (int) $this->option('anzahl'))).' Beitrittserklärung(en) ausgelesen.');

        return self::SUCCESS;
    }
}

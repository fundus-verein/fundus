<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Kassenbuch\Buchungen;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Schreibt Buchungen am letzten Tag ihrer Festschreibungsfrist automatisch fest (Fachkonzept 10.8, I50).
 *
 *     php artisan fundus:festschreiben-nach-frist
 *
 * Nur mit Vereinsparameter kassenbuch.festschreibung_automatisch (Vorgabe aus, 30.11.2026).
 * Der Zeitplan ruft das jeden Abend um 23:30 Uhr auf (routes/console.php).
 */
#[Signature('fundus:festschreiben-nach-frist')]
#[Description('Buchungen am Ende der Festschreibungsfrist automatisch festschreiben (wenn eingeschaltet)')]
final class FestschreibenNachFrist extends Command
{
    public function handle(Buchungen $buchungen): int
    {
        $ergebnis = $buchungen->festschreibenNachFrist(now()->toDateString());
        $this->info($ergebnis['festgeschrieben'].' Buchung(en) festgeschrieben.');
        if ($ergebnis['abgewiesen'] !== []) {
            $this->warn('Abgewiesen (z. B. ohne gültigen Beleg): '.implode(', ', $ergebnis['abgewiesen']));
        }

        return self::SUCCESS;
    }
}

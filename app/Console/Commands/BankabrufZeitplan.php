<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Kassenbuch\Bankabruf;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Bankabruf (Fachkonzept 10.7, 8.12.2026): abgerufene Kontoauszüge aus dem Austauschordner einlesen und zu den
 * Uhrzeiten aus dem Vereinsparameter „Bankabruf: Uhrzeiten“ einen Abruf anfordern.
 *
 *     php artisan fundus:bankabruf            # einmal abholen und, wenn fällig, anfordern (Zeitplan, jede Minute)
 *     php artisan fundus:bankabruf --jetzt    # sofort einen Abruf anfordern, wie der Knopf
 *
 * Ohne Bank-Container (Compose-Profil „bank“) tut der Befehl nichts.
 */
#[Signature('fundus:bankabruf {--jetzt : sofort einen Abruf anfordern}')]
#[Description('Kontoumsätze vom Bank-Container abholen und zu den eingestellten Zeiten einen Abruf anfordern')]
final class BankabrufZeitplan extends Command
{
    public function handle(Bankabruf $bankabruf): int
    {
        if (! $bankabruf->eingerichtet()) {
            $this->line('Kein Bank-Container eingerichtet (Compose-Profil „bank“).');

            return self::SUCCESS;
        }
        if ($this->option('jetzt')) {
            $bankabruf->anfordern('Konsole');
            $this->info('Abruf angefordert.');

            return self::SUCCESS;
        }
        $ergebnis = $bankabruf->zeitplan();
        if ($ergebnis !== null && $ergebnis['dateien'] > 0) {
            $this->info("{$ergebnis['dateien']} Datei(en): {$ergebnis['neu']} neue Umsätze, {$ergebnis['doppelt']} schon vorhanden.");
            foreach ($ergebnis['fehler'] as $fehler) {
                $this->warn($fehler);
            }
        }

        return $ergebnis !== null && $ergebnis['fehler'] !== [] ? self::FAILURE : self::SUCCESS;
    }
}

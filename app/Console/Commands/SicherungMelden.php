<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Betrieb\Sicherungslaeufe;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Trägt einen Lauf von ./fundus sichern ein (docs/technik/sicherung.md), damit Verwaltung › Sicherung ihn zeigt.
 *
 *     php artisan fundus:sicherung-melden erfolg --buendel=fundus-2027-03-01.tar.age --groesse=123 --dokumente=40 \
 *         --migrationen=210 --letzte-migration=2027_01_12_110000_sicherungslauf --ausser-haus=Cloud
 *     php artisan fundus:sicherung-melden fehler --meldung="pg_dump ist fehlgeschlagen."
 *
 * Das Skript ruft das über `docker compose exec app` auf; ein Fehler hier bricht die Sicherung nicht ab.
 */
#[Signature('fundus:sicherung-melden {ergebnis : erfolg oder fehler} {--buendel=} {--groesse=} {--dokumente=} {--migrationen=} {--letzte-migration=} {--ausser-haus=} {--meldung=}')]
#[Description('Einen Lauf der Sicherung (./fundus sichern) in Fundus eintragen')]
final class SicherungMelden extends Command
{
    public function handle(Sicherungslaeufe $laeufe): int
    {
        $ergebnis = (string) $this->argument('ergebnis');
        if (! in_array($ergebnis, ['erfolg', 'fehler'], true)) {
            $this->error('Ergebnis ist „erfolg“ oder „fehler“.');

            return self::INVALID;
        }
        $zahl = function (string $name): ?int {
            $wert = $this->option($name);

            return is_string($wert) && ctype_digit($wert) ? (int) $wert : null;
        };
        $text = fn (string $name): ?string => is_string($this->option($name)) ? $this->option($name) : null;

        $laeufe->melden($ergebnis === 'erfolg', [
            'buendel' => $text('buendel'),
            'groesse' => $zahl('groesse'),
            'dokumente' => $zahl('dokumente'),
            'migrationen' => $zahl('migrationen'),
            'letzte_migration' => $text('letzte-migration'),
            'ausser_haus' => $text('ausser-haus'),
            'meldung' => $text('meldung'),
        ]);
        $this->info('Sicherungslauf eingetragen.');

        return self::SUCCESS;
    }
}

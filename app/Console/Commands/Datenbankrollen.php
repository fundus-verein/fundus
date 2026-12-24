<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Betrieb\Datenbankrollen as Rollen;
use App\Betrieb\Erststart;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Throwable;

/**
 * Nur Rollen, Schema und Erweiterungen einrichten bzw. Kennwörter abgleichen, ohne zu migrieren:
 *
 *     docker compose run --rm migration php artisan fundus:datenbankrollen
 *
 * Braucht das Superuser-Kennwort (.env.owner), darum nur im Dienst "migration". Das Wiederherstellen ruft es vor
 * pg_restore auf, weil der Dump die Rollen als Eigentümer nennt (fundus-wiederherstellen.sh). Sonst erledigt das
 * fundus:erststart bei jedem Start mit.
 */
#[Signature('fundus:datenbankrollen')]
#[Description('Datenbankrollen und Schema anlegen bzw. Kennwörter abgleichen (als Superuser, ohne Migration)')]
final class Datenbankrollen extends Command
{
    public function handle(Erststart $pruefung, Rollen $rollen): int
    {
        if (! Rollen::moeglich()) {
            $this->error('POSTGRES_PASSWORD fehlt: nur im Dienst "migration" aufrufen (.env.owner).');

            return self::FAILURE;
        }
        if (! $pruefung->warteAufDatenbank(verbindung: Rollen::VERBINDUNG, aufbauen: $rollen->verbindung(...))) {
            $this->error('Die Datenbank antwortet nicht oder lehnt das Superuser-Kennwort ab.');

            return self::FAILURE;
        }
        try {
            $this->info($rollen->einrichten() === 'angelegt' ? 'Rollen und Schema angelegt.' : 'Rollen vorhanden, Kennwörter abgeglichen.');
        } catch (Throwable $fehler) {
            $this->error('Rollen ließen sich nicht einrichten: '.$fehler->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}

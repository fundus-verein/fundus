<?php

declare(strict_types=1);

namespace App\Betrieb;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hilfen für den Start des Containers (fundus:erststart): auf die Datenbank warten und erkennen,
 * ob sie noch leer ist (nur für die Meldung „Weiter mit ersteinrichtung“). Migriert wird bei jedem
 * Start, siehe App\Console\Commands\Erststart und docs/technik/installation.md, Abschnitt 3.
 */
final class Erststart
{
    public function verbindung(): ConnectionInterface
    {
        return DB::connection('pgsql_owner');
    }

    /**
     * Wartet, bis die Datenbank antwortet (höchstens $sekunden). Ein abgelehntes Kennwort (SQLSTATE 28P01) wird nicht
     * besser durch Warten: dann sofort false.
     *
     * @param  (callable(): ConnectionInterface)|null  $aufbauen
     */
    public function warteAufDatenbank(int $sekunden = 60, string $verbindung = 'pgsql_owner', ?callable $aufbauen = null): bool
    {
        for ($i = 0; $i < $sekunden; $i++) {
            try {
                ($aufbauen !== null ? $aufbauen() : DB::connection($verbindung))->select('select 1');

                return true;
            } catch (QueryException $fehler) {
                DB::purge($verbindung);
                if (str_contains($fehler->getMessage(), '28P01') || str_contains($fehler->getMessage(), 'password authentication failed')) {
                    return false;
                }
                sleep(1);
            }
        }

        return false;
    }

    public function noetig(): bool
    {
        $schema = Schema::connection('pgsql_owner');
        if (! $schema->hasTable('migrations')) {
            return true;
        }

        return $this->verbindung()->table('migrations')->doesntExist();
    }
}

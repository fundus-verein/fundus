<?php

declare(strict_types=1);

namespace App\Betrieb;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;
use RuntimeException;

/**
 * Rollen, Schema und Erweiterungen der Fundus-Datenbank (E-06), eingerichtet vom Einmal-Dienst "migration" als
 * Superuser (fundus:erststart, Kennwort aus .env.owner).
 *
 * Bis zum 4.12.2026 tat das docker/postgres/10-rollen.sh beim allerersten Start des Datenbank-Containers. Dafür
 * brauchte der Server zwei eigene Dateien (Bind-Mounts), und ein späterer Kennwortwechsel ging nur von Hand. Jetzt:
 *
 *   - Fehlt die Rolle fundus_owner (leere Datenbank): docker/postgres/rollen.sql ausführen, dieselbe Datei wie in
 *     Entwicklung und CI (eine Quelle). Die psql-Variablen ersetzt diese Klasse durch sicher zitierte Werte.
 *   - Sonst: die Kennwörter der drei Rollen an .env und .env.owner angleichen (nur, wo eins gesetzt ist) und fehlende
 *     Erweiterungen anlegen. Ein neues Kennwort in der .env gilt damit nach dem nächsten "docker compose up -d".
 *
 * Danach arbeitet niemand mehr als Superuser mit der Fundus-Datenbank.
 */
final class Datenbankrollen
{
    /** Erweiterungen, die Migrationen voraussetzen; dieselben wie am Ende von docker/postgres/rollen.sql */
    public const ERWEITERUNGEN = ['btree_gist', 'pg_trgm'];

    public const VERBINDUNG = 'pgsql_superuser';

    /** Ist das Superuser-Kennwort bekannt? Nur im Dienst "migration"; in Entwicklung und CI nicht. */
    public static function moeglich(): bool
    {
        return (string) (((array) config('database.superuser'))['password'] ?? '') !== '';
    }

    public function verbindung(): Connection
    {
        config(['database.connections.'.self::VERBINDUNG => (array) config('database.superuser') + (array) config('database.connections.pgsql_owner')]);

        return DB::connection(self::VERBINDUNG);
    }

    /**
     * @return 'angelegt'|'abgeglichen'
     */
    public function einrichten(): string
    {
        try {
            $db = $this->verbindung();
            $neu = $db->scalar("SELECT NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'fundus_owner')");
            // Über PDO direkt: rollen.sql sind mehrere Anweisungen mit eingesetzten (zitierten) Kennwörtern
            $pdo = $db->getPdo();
            if ($neu === true) {
                $pdo->exec($this->rollenSql($pdo));

                return 'angelegt';
            }

            foreach ($this->kennwoerter() as $rolle => $kennwort) {
                if ($kennwort !== '') {
                    $pdo->exec('ALTER ROLE '.$rolle.' PASSWORD '.$pdo->quote($kennwort));
                }
            }
            foreach (self::ERWEITERUNGEN as $erweiterung) {
                $db->statement("CREATE EXTENSION IF NOT EXISTS {$erweiterung} SCHEMA public");
            }

            return 'abgeglichen';
        } finally {
            DB::purge(self::VERBINDUNG);
        }
    }

    /** rollen.sql mit eingesetzten Kennwörtern und Datenbanknamen, wie psql -v … sie einsetzen würde */
    public function rollenSql(PDO $pdo): string
    {
        $sql = (string) file_get_contents(base_path('docker/postgres/rollen.sql'));
        $kennwoerter = $this->kennwoerter();
        foreach (['fundus_owner' => 'owner_kennwort', 'fundus_app' => 'app_kennwort', 'fundus_sicherung' => 'sicherung_kennwort'] as $rolle => $variable) {
            if ($kennwoerter[$rolle] === '') {
                throw new RuntimeException("Kennwort für {$rolle} fehlt (.env bzw. .env.owner).");
            }
            $sql = str_replace(":'{$variable}'", (string) $pdo->quote($kennwoerter[$rolle]), $sql);
        }
        $datenbank = (string) config('database.connections.pgsql_owner.database');
        $sql = str_replace(':"DBNAME"', '"'.str_replace('"', '""', $datenbank).'"', $sql);

        if (preg_match('/:[\'"][a-z_]+[\'"]/i', $sql, $rest) === 1) {
            throw new RuntimeException("rollen.sql enthält eine unbekannte psql-Variable: {$rest[0]}");
        }

        return $sql;
    }

    /** @return array{fundus_owner: string, fundus_app: string, fundus_sicherung: string} */
    private function kennwoerter(): array
    {
        return [
            'fundus_owner' => (string) config('database.connections.pgsql_owner.password'),
            'fundus_app' => (string) config('database.connections.pgsql.password'),
            'fundus_sicherung' => (string) config('database.sicherung.password'),
        ];
    }
}

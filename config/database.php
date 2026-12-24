<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Datenbank: nur PostgreSQL 18
|--------------------------------------------------------------------------
|
| Fundus braucht Funktionen, die es nur in PostgreSQL 18 gibt: zeitliche
| Schlüssel (UNIQUE ... WITHOUT OVERLAPS), zeitliche Fremdschlüssel
| (FOREIGN KEY ... PERIOD), Rollen und Trigger für das Änderungsprotokoll.
| Deshalb gibt es hier bewusst keine Verbindungen für SQLite oder MySQL
| (Entscheidung E-02, docs/technik/entscheidungen.md).
|
| Es gibt zwei Verbindungen auf dieselbe Datenbank, mit zwei Rollen:
|
|   pgsql        Rolle fundus_app: die laufende Anwendung. Darf Daten lesen
|                und schreiben, aber keine Tabellen anlegen oder ändern (kein
|                DDL) und das Änderungsprotokoll nur lesen.
|   pgsql_owner  Rolle fundus_owner: besitzt das Schema "fundus" und führt
|                die Migrationen aus. Wird nur beim Einrichten und bei
|                Updates benutzt: php artisan migrate --database=pgsql_owner
|
| Warum zwei Rollen? Würde die Anwendung als Eigentümer laufen, könnte eine
| Sicherheitslücke in der Anwendung auch Trigger abschalten oder das
| Protokoll leeren (Entscheidung E-06).
*/

$verbindung = static fn (string $benutzer, string $kennwort): array => [
    'driver' => 'pgsql',
    'url' => env('DB_URL'),
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => env('DB_PORT', '5432'),
    'database' => env('DB_DATABASE', 'fundus'),
    'username' => $benutzer,
    'password' => $kennwort,
    'charset' => 'utf8',
    'prefix' => '',
    'prefix_indexes' => true,
    // Alle Tabellen liegen im Schema "fundus" (docker/postgres/rollen.sql).
    // "public" bleibt im Suchpfad, weil dort die Erweiterungen btree_gist und pg_trgm liegen.
    'search_path' => 'fundus,public',
    // Gleiche Zeitzone wie die Anwendung (config/app.php). Laravel übergibt Zeitpunkte als Text
    // ohne Zeitzone; ohne diese Einstellung läse PostgreSQL sie als UTC, und "heute" (current_date)
    // wäre zwischen Mitternacht und 1 bzw. 2 Uhr noch gestern.
    'timezone' => env('APP_TIMEZONE', 'Europe/Berlin'),
    'sslmode' => env('DB_SSLMODE', 'prefer'),
];

return [

    'default' => env('DB_CONNECTION', 'pgsql'),

    'connections' => [
        'pgsql' => $verbindung(
            (string) env('DB_USERNAME', 'fundus_app'),
            (string) env('DB_PASSWORD', ''),
        ),
        'pgsql_owner' => $verbindung(
            (string) env('DB_OWNER_USERNAME', 'fundus_owner'),
            (string) env('DB_OWNER_PASSWORD', ''),
        ),
    ],

    // Superuser, nur im Einmal-Dienst "migration" bekannt (.env.owner): legt in fundus:erststart die Rollen, das Schema
    // und fehlende Erweiterungen an und gleicht die Kennwörter der Rollen an (App\Betrieb\Datenbankrollen, E-06).
    // Sonst arbeitet niemand als Superuser. Leer in der Anwendung, in Entwicklung und CI.
    'superuser' => [
        'username' => (string) env('POSTGRES_USER', 'postgres'),
        'password' => (string) env('POSTGRES_PASSWORD', ''),
    ],

    // Kennwort der Sicherungsrolle fundus_sicherung (nur lesen, pg_dump). Auch das kennt nur der Dienst "migration".
    'sicherung' => [
        'password' => (string) env('DB_SICHERUNG_PASSWORD', ''),
    ],

    'migrations' => [
        'table' => 'migrations',
        'update_date_on_publish' => true,
    ],

    // Redis wird nicht verwendet (Cache, Sitzungen und Warteschlange liegen in PostgreSQL).
    'redis' => [],

];

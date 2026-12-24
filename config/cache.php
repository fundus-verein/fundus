<?php

declare(strict_types=1);

use Illuminate\Support\Str;

/*
| Zwischenspeicher (Cache). Fundus nutzt dafür PostgreSQL (Tabelle cache),
| damit kein eigener Redis-Dienst betrieben werden muss.
| "array" lebt nur für eine Anfrage und wird in Tests benutzt.
*/

return [

    'default' => env('CACHE_STORE', 'database'),

    'stores' => [

        'array' => [
            'driver' => 'array',
            'serialize' => false,
        ],

        'database' => [
            'driver' => 'database',
            'connection' => env('DB_CACHE_CONNECTION'),
            'table' => env('DB_CACHE_TABLE', 'cache'),
            'lock_connection' => env('DB_CACHE_LOCK_CONNECTION'),
            'lock_table' => env('DB_CACHE_LOCK_TABLE'),
        ],

        'file' => [
            'driver' => 'file',
            'path' => storage_path('framework/cache/data'),
            'lock_path' => storage_path('framework/cache/locks'),
        ],

    ],

    // Vorsilbe für alle Schlüssel, falls sich mehrere Anwendungen einen Speicher teilen.
    'prefix' => env('CACHE_PREFIX', Str::slug((string) env('APP_NAME', 'fundus')).'-cache-'),

    // Keine PHP-Objekte aus dem Cache wiederherstellen (Schutz vor
    // Angriffen über manipulierte, serialisierte Daten).
    'serializable_classes' => false,

];

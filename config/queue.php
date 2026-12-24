<?php

declare(strict_types=1);

/*
| Warteschlange für Hintergrundaufgaben (z. B. Mailversand, Exporte).
| Die Aufträge liegen in PostgreSQL (Tabelle jobs); abgearbeitet werden sie
| vom Dienst "hintergrund" in compose.yaml. "sync" führt alles sofort aus
| und wird in Tests benutzt.
*/

return [

    'default' => env('QUEUE_CONNECTION', 'database'),

    'connections' => [

        'sync' => [
            'driver' => 'sync',
        ],

        'database' => [
            'driver' => 'database',
            'connection' => env('DB_QUEUE_CONNECTION'),
            'table' => env('DB_QUEUE_TABLE', 'jobs'),
            'queue' => env('DB_QUEUE', 'default'),
            // Nach so vielen Sekunden gilt ein hängender Auftrag als gescheitert
            // und wird erneut versucht. Muss länger sein als der längste Auftrag
            // (DokumentMitKiLesen: 900 s), sonst holt der Hintergrund einen noch
            // laufenden oder abgestürzten Auftrag zu früh wieder und verwirft ihn
            // als „attempted too many times“ (23.11.2026).
            'retry_after' => (int) env('DB_QUEUE_RETRY_AFTER', 960),
            'after_commit' => false,
        ],

    ],

    // Stapel von Aufträgen (Bus::batch) und gescheiterte Aufträge, beide in PostgreSQL.
    'batching' => [
        'database' => env('DB_CONNECTION', 'pgsql'),
        'table' => 'job_batches',
    ],

    'failed' => [
        'driver' => env('QUEUE_FAILED_DRIVER', 'database-uuids'),
        'database' => env('DB_CONNECTION', 'pgsql'),
        'table' => 'failed_jobs',
    ],

];

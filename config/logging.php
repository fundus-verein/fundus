<?php

declare(strict_types=1);

use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Processor\PsrLogMessageProcessor;

/*
| Protokollierung (technische Logs, nicht das fachliche Änderungsprotokoll).
| Im Container schreibt Fundus nach stderr, dort sammelt Docker die Logs ein
| (LOG_CHANNEL=stderr, gesetzt im Dockerfile). Lokal landet alles in
| storage/logs/laravel.log.
| Personenbezogene Daten gehören nicht ins Log (docs/vvt/toms.md).
*/

return [

    'default' => env('LOG_CHANNEL', 'stack'),

    // Hinweise auf veraltete Funktionen: standardmäßig verworfen.
    'deprecations' => [
        'channel' => env('LOG_DEPRECATIONS_CHANNEL', 'null'),
        'trace' => env('LOG_DEPRECATIONS_TRACE', false),
    ],

    'channels' => [

        // Sammelkanal: verteilt auf die in LOG_STACK genannten Kanäle.
        'stack' => [
            'driver' => 'stack',
            'channels' => explode(',', (string) env('LOG_STACK', 'single')),
            'ignore_exceptions' => false,
        ],

        'single' => [
            'driver' => 'single',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'replace_placeholders' => true,
        ],

        // Eine Datei je Tag, ältere werden nach LOG_DAILY_DAYS Tagen gelöscht.
        'daily' => [
            'driver' => 'daily',
            'path' => storage_path('logs/laravel.log'),
            'level' => env('LOG_LEVEL', 'debug'),
            'max_files' => env('LOG_DAILY_DAYS', 14),
            'replace_placeholders' => true,
        ],

        'stderr' => [
            'driver' => 'monolog',
            'level' => env('LOG_LEVEL', 'debug'),
            'handler' => StreamHandler::class,
            'handler_with' => [
                'stream' => 'php://stderr',
            ],
            'formatter' => env('LOG_STDERR_FORMATTER'),
            'processors' => [PsrLogMessageProcessor::class],
        ],

        'null' => [
            'driver' => 'monolog',
            'handler' => NullHandler::class,
        ],

        // Notfall: wird benutzt, wenn ein anderer Kanal selbst ausfällt.
        'emergency' => [
            'path' => storage_path('logs/laravel.log'),
        ],

    ],

];

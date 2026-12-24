<?php

declare(strict_types=1);

/*
| E-Mail-Versand. Im Betrieb über SMTP an das eigene Vereinspostfach
| (EU-Anbieter, Entscheidung im Fachkonzept). Vorgabe ist "log": Mails
| werden nur ins Log geschrieben, damit beim Ausprobieren nichts
| versehentlich verschickt wird.
*/

return [

    'default' => env('MAIL_MAILER', 'log'),

    'mailers' => [

        'smtp' => [
            'transport' => 'smtp',
            'scheme' => env('MAIL_SCHEME'),
            'url' => env('MAIL_URL'),
            'host' => env('MAIL_HOST', '127.0.0.1'),
            'port' => env('MAIL_PORT', 587),
            'username' => env('MAIL_USERNAME'),
            'password' => env('MAIL_PASSWORD'),
            'timeout' => null,
            'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url((string) env('APP_URL', 'http://localhost'), PHP_URL_HOST)),
        ],

        'log' => [
            'transport' => 'log',
            'channel' => env('MAIL_LOG_CHANNEL'),
        ],

        // Nur für Tests: Mails werden im Speicher gesammelt.
        'array' => [
            'transport' => 'array',
        ],

    ],

    // Absender aller Mails.
    'from' => [
        'address' => env('MAIL_FROM_ADDRESS', 'verein@example.org'),
        'name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Fundus')),
    ],

];

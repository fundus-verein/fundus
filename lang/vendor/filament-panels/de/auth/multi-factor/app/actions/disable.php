<?php

declare(strict_types=1);

/*
| Duzt die deutsche Filament-Übersetzung: Die Verwaltung duzt überall (22.12.2026). Laravel legt diese Datei
| über die des Pakets; was hier nicht steht, kommt weiter aus dem Paket. Test: OberflaechentexteTest.
*/

return [
    'modal' => [
        'description' => 'Willst du die Authenticator-App wirklich nicht mehr verwenden? Dein Konto ist dann schlechter geschützt.',
        'form' => [
            'code' => [
                'label' => 'Gib den 6-stelligen Code aus der Authenticator-App ein',
                'messages' => [
                    'rate_limited' => 'Zu viele Versuche. Bitte versuche es später noch einmal.',
                ],
            ],
            'recovery_code' => [
                'label' => 'Oder gib einen Wiederherstellungscode ein',
                'messages' => [
                    'rate_limited' => 'Zu viele Versuche. Bitte versuche es später noch einmal.',
                ],
            ],
        ],
    ],
];

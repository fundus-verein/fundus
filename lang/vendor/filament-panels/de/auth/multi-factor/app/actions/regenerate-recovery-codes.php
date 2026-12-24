<?php

declare(strict_types=1);

/*
| Duzt die deutsche Filament-Übersetzung: Die Verwaltung duzt überall (22.12.2026). Laravel legt diese Datei
| über die des Pakets; was hier nicht steht, kommt weiter aus dem Paket. Test: OberflaechentexteTest.
*/

return [
    'modal' => [
        'description' => 'Hast du deine Wiederherstellungscodes verloren, erzeugst du hier neue. Die alten gelten dann sofort nicht mehr.',
        'form' => [
            'code' => [
                'label' => 'Gib den 6-stelligen Code aus der Authenticator-App ein',
                'messages' => [
                    'rate_limited' => 'Zu viele Versuche. Bitte versuche es später noch einmal.',
                ],
            ],
            'password' => [
                'label' => 'Gib dein aktuelles Passwort ein',
            ],
        ],
    ],
    'show_new_recovery_codes' => [
        'modal' => [
            'description' => 'Bitte bewahre diese Wiederherstellungscodes an einem sicheren Ort auf. Sie erscheinen nur dieses eine Mal; du brauchst sie, wenn du den Zugang zu deiner Authenticator-App verlierst:',
        ],
    ],
];

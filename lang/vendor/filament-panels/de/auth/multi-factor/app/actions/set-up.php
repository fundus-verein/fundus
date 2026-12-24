<?php

declare(strict_types=1);

/*
| Duzt die deutsche Filament-Übersetzung: Die Verwaltung duzt überall (22.12.2026). Laravel legt diese Datei
| über die des Pakets; was hier nicht steht, kommt weiter aus dem Paket. Test: OberflaechentexteTest.
*/

return [
    'modal' => [
        'description' => 'Du brauchst eine App wie Google Authenticator (<x-filament::link href="https://itunes.apple.com/us/app/google-authenticator/id388497605" target="_blank">iOS</x-filament::link>, <x-filament::link href="https://play.google.com/store/apps/details?id=com.google.android.apps.authenticator2" target="_blank">Android</x-filament::link>).',
        'content' => [
            'qr_code' => [
                'instruction' => 'Scanne diesen QR-Code mit deiner Authenticator-App:',
            ],
            'text_code' => [
                'instruction' => 'Oder gib diesen Code von Hand ein:',
            ],
            'recovery_codes' => [
                'instruction' => 'Bitte bewahre diese Wiederherstellungscodes an einem sicheren Ort auf. Sie erscheinen nur dieses eine Mal; du brauchst sie, wenn du den Zugang zu deiner Authenticator-App verlierst:',
            ],
        ],
        'form' => [
            'code' => [
                'label' => 'Gib den 6-stelligen Code aus der Authenticator-App ein',
                'below_content' => 'Du brauchst den 6-stelligen Code aus deiner Authenticator-App bei jeder Anmeldung und bei heiklen Schritten.',
                'messages' => [
                    'rate_limited' => 'Zu viele Versuche. Bitte versuche es später noch einmal.',
                ],
            ],
        ],
    ],
];

<?php

declare(strict_types=1);

/*
| Duzt die deutsche Filament-Übersetzung: Die Verwaltung duzt überall (22.12.2026). Laravel legt diese Datei
| über die des Pakets; was hier nicht steht, kommt weiter aus dem Paket. Test: OberflaechentexteTest.
*/

return [
    'modal' => [
        'description' => 'Bei jeder Anmeldung und bei heiklen Schritten schicken wir dir einen 6-stelligen Code per E-Mail. Mit dem ersten schließt du die Einrichtung ab.',
        'form' => [
            'code' => [
                'label' => 'Gib den 6-stelligen Code aus unserer E-Mail ein',
                'actions' => [
                    'resend' => [
                        'notifications' => [
                            'resent' => [
                                'title' => 'Wir haben dir einen neuen Code per E-Mail geschickt',
                            ],
                            'throttled' => [
                                'title' => 'Zu viele Codes angefordert. Bitte warte etwas.',
                            ],
                        ],
                    ],
                ],
                'messages' => [
                    'rate_limited' => 'Zu viele Versuche. Bitte versuche es später noch einmal.',
                ],
            ],
        ],
    ],
];

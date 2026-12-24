<?php

declare(strict_types=1);

/*
| Duzt die deutsche Filament-Übersetzung: Die Verwaltung duzt überall (22.12.2026). Laravel legt diese Datei
| über die des Pakets; was hier nicht steht, kommt weiter aus dem Paket. Test: OberflaechentexteTest.
*/

return [
    'form' => [
        'current_password' => [
            'below_content' => 'Bitte bestätige zur Sicherheit dein Passwort.',
        ],
    ],
    'notifications' => [
        'email_change_verification_sent' => [
            'body' => 'Wir haben einen Link an :email geschickt. Erst wenn du ihn öffnest, gilt die neue E-Mail-Adresse.',
        ],
        'throttled' => [
            'title' => 'Zu viele Anfragen. Bitte versuche es in :seconds Sekunden noch einmal.',
            'body' => 'Bitte versuche es in :seconds Sekunden noch einmal.',
        ],
    ],
];

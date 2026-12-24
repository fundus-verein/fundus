<?php

declare(strict_types=1);

use App\Models\User;

/*
| Anmeldung: Sitzung gegen die Tabelle users, zwei Guards. "web" ist die
| Verwaltung (Filament, zweiter Faktor Pflicht für alle Verwaltungskonten,
| App\Filament\Seiten\Anmeldung), "portal" das Mitgliederportal ohne
| Zugang zur Verwaltung (Fachkonzept 15.2, I42).
*/

return [

    // Standard: Anmeldung über die Sitzung ("web") gegen die Tabelle users.
    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    // Nur Devcontainer: ohne zweiten Faktor, Anmeldung mit Kurznamen (App\Zugang\DemoAnmeldung).
    // Wirkt nie in Produktion.
    'demo_anmeldung' => (bool) env('AUTH_DEMO_ANMELDUNG', false),
    // Zweite Sicherung: FUNDUS_DEVCONTAINER setzt .devcontainer/compose.yaml; in .env.example steht
    // die Zeile bewusst nicht. Ohne sie wirkt der Schalter nicht.
    'devcontainer' => (bool) env('FUNDUS_DEVCONTAINER', false),

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],

        // Mitgliederportal (Fachkonzept 15.2): dieselben Konten, aber eine eigene Anmeldung. Wer im
        // Portal angemeldet ist, ist damit nicht in der Verwaltung angemeldet; dort gilt weiter die
        // Pflicht zum zweiten Faktor (I42).
        'portal' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    'providers' => [
        // „fundus“ = Laravels Eloquent-Anbieter, der seine eigenen Schreibzugriffe (Merk-Token, neuer Kennwort-Hash)
        // als Vorgang ins Änderungsprotokoll stellt (App\Zugang\Kontoanbieter, E-07)
        'users' => [
            'driver' => 'fundus',
            'model' => env('AUTH_MODEL', User::class),
        ],
    ],

    // Kennwort zurücksetzen: Link 60 Minuten gültig, höchstens einer pro Minute.
    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    // Nach so vielen Sekunden muss das Kennwort für heikle Aktionen erneut
    // eingegeben werden (Standard 15 Minuten).
    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 900),

];

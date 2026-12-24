<?php

declare(strict_types=1);

/*
| Grundeinstellungen der Anwendung. Die Werte kommen aus der .env-Datei
| (Vorlage: .env.example). Hier stehen nur die Vorgaben, falls ein Wert fehlt.
*/

return [

    // Name der Anwendung, erscheint z. B. in Benachrichtigungen.
    'name' => env('APP_NAME', 'Fundus'),

    // Umgebung: production, local oder testing. Im Zweifel production,
    // damit nie versehentlich Fehlerdetails sichtbar werden.
    'env' => env('APP_ENV', 'production'),

    /*
    | Stand des Codes für die Anzeige in der Oberfläche (App\Support\Version). Im Docker-Image
    | setzt der Bau beide Werte (Build-Args FUNDUS_COMMIT, FUNDUS_VERSION). Fehlen sie, etwa im
    | Devcontainer, liest Fundus den Stand aus dem Git-Verzeichnis.
    */
    'commit' => env('FUNDUS_COMMIT'),
    'release' => env('FUNDUS_VERSION'),

    // Zahlen an den Reitern (App\Filament\Reiterzaehler); in Tests aus, weil jede Seite sonst alle Arbeitslisten zählt
    'reiterzaehler' => (bool) env('FUNDUS_REITERZAEHLER', true),

    // Fehlerdetails im Browser anzeigen. Im Betrieb immer aus.
    'debug' => (bool) env('APP_DEBUG', false),

    // Öffentliche Adresse, wird für Links in E-Mails und auf der Konsole gebraucht.
    'url' => env('APP_URL', 'http://localhost'),

    // Eigene Adresse des Mitgliederportals (optional, App\Portal\Portaladresse), z. B. https://portal.example.org.
    // Leer: Das Portal liegt unter APP_URL/portal.
    'portal_url' => env('PORTAL_URL'),

    // Zeitzone und Sprache: Fundus arbeitet in deutscher Zeit und auf Deutsch.
    'timezone' => env('APP_TIMEZONE', 'Europe/Berlin'),
    'locale' => env('APP_LOCALE', 'de'),
    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'de'),
    'faker_locale' => env('APP_FAKER_LOCALE', 'de_DE'),

    // Schlüssel für die Verschlüsselung (Sitzungen, verschlüsselte Spalten).
    // Erzeugen mit: php artisan key:generate. Alte Schlüssel kommagetrennt in
    // APP_PREVIOUS_KEYS, damit nach einem Schlüsselwechsel Altes lesbar bleibt.
    'cipher' => 'AES-256-CBC',
    'key' => env('APP_KEY'),
    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    // Eigener Schlüssel für den Suchwert verschlüsselter IBANs (HMAC, E-08). Getrennt vom APP_KEY,
    // damit ein Wechsel des einen nicht den anderen erzwingt. Gehört wie der APP_KEY in jede Sicherung.
    'suchwert_key' => env('FUNDUS_SUCHWERT_KEY'),

    // Wartungsmodus (php artisan down): Zustand als Datei auf dem Server.
    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];

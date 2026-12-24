<?php

declare(strict_types=1);

use Illuminate\Support\Str;

/*
| Sitzungen (wer ist angemeldet). Sie liegen verschlüsselt in PostgreSQL
| (Tabelle sessions). Vorgaben sind bewusst streng, weil Fundus
| Mitglieds- und Bankdaten verwaltet (docs/vvt/toms.md).
*/

return [

    'driver' => env('SESSION_DRIVER', 'database'),

    // Höchstdauer einer Sitzung ohne Aktivität. Die fachliche Abmeldung nach Inaktivität
    // steuert der Vereinsparameter anmeldung.abmeldung_nach_minuten (Middleware
    // AbmeldungNachInaktivitaet). Dieser Wert ist nur die Obergrenze und entspricht der
    // Leitplanke des Parameters (240 Minuten).
    'lifetime' => (int) env('SESSION_LIFETIME', 240),

    'expire_on_close' => env('SESSION_EXPIRE_ON_CLOSE', false),

    // Sitzungsinhalt verschlüsselt speichern.
    'encrypt' => env('SESSION_ENCRYPT', true),

    'files' => storage_path('framework/sessions'),
    'connection' => env('SESSION_CONNECTION'),
    'table' => env('SESSION_TABLE', 'sessions'),
    'store' => env('SESSION_STORE'),

    // Bei 2 von 100 Anfragen werden abgelaufene Sitzungen aufgeräumt.
    'lottery' => [2, 100],

    // Cookie: nur über HTTPS (Vorgabe: ja, sobald APP_URL mit https:// beginnt; SESSION_SECURE_COOKIE überschreibt),
    // nicht per JavaScript lesbar, nicht bei fremden Seiten mitgeschickt.
    'cookie' => env(
        'SESSION_COOKIE',
        Str::slug((string) env('APP_NAME', 'fundus')).'-sitzung'
    ),
    'path' => env('SESSION_PATH', '/'),
    'domain' => env('SESSION_DOMAIN'),
    'secure' => env('SESSION_SECURE_COOKIE', str_starts_with((string) env('APP_URL', ''), 'https://')),
    'http_only' => env('SESSION_HTTP_ONLY', true),
    'same_site' => env('SESSION_SAME_SITE', 'lax'),
    'partitioned' => env('SESSION_PARTITIONED_COOKIE', false),

    // Sitzungsdaten als JSON statt als serialisierte PHP-Objekte.
    'serialization' => 'json',

];

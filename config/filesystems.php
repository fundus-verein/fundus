<?php

declare(strict_types=1);

/*
| Dateiablagen. "local" ist privat (nur über die Anwendung erreichbar),
| "public" ist über /storage im Browser abrufbar. Belege und Dokumente
| gehören immer nach "dokumente". Die Sicherung auf das NAS (WebDAV) ist
| keine Ablage der Anwendung, sondern läuft über scripts/sicherung (rclone).
*/

return [

    'default' => env('FILESYSTEM_DISK', 'local'),

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            // Keine Download-Route für die private Ablage (Sicherheitsprüfung 19.11.2026, N5): Unter ihr liegt
            // auch "dokumente". Dateien gibt nur DokumentHerunterladen nach einer Rechteprüfung heraus.
            'serve' => false,
            'throw' => false,
            'report' => false,
        ],

        // Dateien des DMS (Fachkonzept 11.7), benannt nach ihrem SHA-256 und nie überschrieben.
        // Nur über App\Dokumente\Dokumente erreichbar, nie direkt über eine Adresse.
        'dokumente' => [
            'driver' => 'local',
            'root' => storage_path('app/private/dokumente'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],

        // Hochgeladene Anlagen eines Förderantrag-Entwurfs, bis er eingereicht wird (Fachkonzept 13.3). Anders als in
        // "dokumente" sind diese Dateien löschbar: Sie sind noch kein Teil der Akte. Beim Einreichen gehen sie als
        // Dokument in den DMS-Kern, beim Ablauf des Entwurfs werden sie gelöscht.
        'formularanlagen' => [
            'driver' => 'local',
            'root' => storage_path('app/private/formularanlagen'),
            'serve' => false,
            'throw' => true,
            'report' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim((string) env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

    ],

    // php artisan storage:link legt diese Verknüpfung an.
    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];

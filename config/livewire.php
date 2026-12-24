<?php

declare(strict_types=1);

use App\Dokumente\Hochladegrenzen;

/*
 * Nur was von der Livewire-Vorgabe abweicht; alles andere ergänzt Livewire selbst (mergeConfigFrom).
 *
 * Hochladen: eine Grenze an allen Stellen (Sicherheitsprüfung 19.11.2026, M7). Livewire lässt die größte Datei zu,
 * die Fundus überhaupt annimmt (App\Dokumente\Hochladegrenzen::anfrage, heute die ZIP-Datei im Dialog „Dokumente
 * ablegen“); jedes Feld prüft weiter selbst auf seine kleinere Grenze. Ohne diese Datei ließe Livewire nur 12 MB zu.
 * Die Grenze je Dokument steht in der .env (FUNDUS_HOCHLADEN_MB, config/hochladen.php, 30.11.2026). Hier steht
 * env() statt config(), weil die Konfiguration beim Laden dieser Datei noch nicht bereitsteht. PHP erlaubt etwas
 * mehr (docker/frankenphp/fundus.ini, start.sh), damit die Meldung von Fundus kommt. Test: Betrieb\UploadgrenzeTest.
 */
return [
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK'),
        // in KB, wie die Regel "max" von Laravel
        'rules' => ['required', 'file', 'max:'.intdiv(Hochladegrenzen::anfrage(
            (int) env('FUNDUS_HOCHLADEN_MB', Hochladegrenzen::VORGABE_MB),
            (int) env('POSTFACH_HOECHSTGROESSE_MB', Hochladegrenzen::MAIL_VORGABE_MB),
        ), 1024)],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => [
            'png', 'gif', 'bmp', 'svg', 'wav', 'mp4',
            'mov', 'avi', 'wmv', 'mp3', 'm4a',
            'jpg', 'jpeg', 'mpga', 'webp', 'wma',
        ],
        // Minuten, so lange gilt die signierte Adresse für einen Upload (FUNDUS_HOCHLADEN_MINUTEN, config/hochladen.php)
        'max_upload_time' => (int) env('FUNDUS_HOCHLADEN_MINUTEN', 5),
        'cleanup' => true,
    ],
];

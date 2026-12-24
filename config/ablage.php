<?php

declare(strict_types=1);

/*
| Externe Ablage (Fachkonzept 18.5, E-17; docs/technik/ablage.md). Jedes Ziel ist ein rclone-Pfad
| „<remote>:<ordner>“, das Remote steht in der .env als RCLONE_CONFIG_<NAME>_… (keine Konfigurationsdatei).
| Leer = dieser Teil ist aus. Zugangsdaten gehören nicht in die Datenbank: Wer Vereinsparameter ändern darf,
| soll nicht das Kennwort des Ablagekontos sehen.
*/

return [

    'ziele' => [
        // Dokumentablage: Fundus schreibt jede Dokumentversion einmal hierher (nur schreiben)
        'dokumente' => env('FUNDUS_ABLAGE_DOKUMENTE'),
        // Monatlicher Vereins-Export (18.4): je Monat ein Ordner (nur schreiben)
        'export' => env('FUNDUS_ABLAGE_EXPORT'),
        // Import-Ordner: Fundus holt Dateien ab und legt sie in den Posteingang (lesen und löschen)
        'import' => env('FUNDUS_ABLAGE_IMPORT'),
    ],

    // Kennwörter, die Fundus an geschützten PDF-Dateien ausprobiert (Mail, Import, Upload), durch Leerzeichen
    // getrennt, z. B. das Kennwort des Scanners oder der Bank. Leer = nur Dateien ohne Öffnungskennwort.
    'pdf_kennwoerter' => env('FUNDUS_PDF_KENNWOERTER'),

    // Wie rclone heißt und wie lange ein Aufruf höchstens dauert (Sekunden). Technische Werte der Installation.
    'rclone' => env('FUNDUS_RCLONE', 'rclone'),
    'zeitlimit' => (int) env('FUNDUS_ABLAGE_ZEITLIMIT', 300),

];

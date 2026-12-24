<?php

declare(strict_types=1);

use App\Dokumente\Hochladegrenzen;

/*
| Hochladen (Fachkonzept 11.7, 30.11.2026): technische Werte der Installation, keine Vereinsparameter.
| Alles Weitere rechnet App\Dokumente\Hochladegrenzen daraus; config/livewire.php und start.sh (PHP) folgen.
| Ein Reverse-Proxy davor muss so große Anfragen durchlassen (docs/technik/installation.md).
*/

return [

    // Größtes Dokument in MB (PDF, Bild, XML). E-Mail- und ZIP-Grenze wachsen mit.
    'dokument_mb' => (int) env('FUNDUS_HOCHLADEN_MB', Hochladegrenzen::VORGABE_MB),

    // So lange darf ein einzelner Upload dauern, in Minuten (Livewire max_upload_time). Bei großen Dateien
    // über eine langsame Leitung höher setzen.
    'minuten' => (int) env('FUNDUS_HOCHLADEN_MINUTEN', 5),

];

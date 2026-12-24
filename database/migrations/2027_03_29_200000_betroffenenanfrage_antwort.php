<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Die Antwort auf eine Betroffenenanfrage als Nachricht aus dem Kommunikationsverlauf (Fachkonzept 17.3). Rechte und Protokoll bleiben. */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE betroffenenanfrage ADD COLUMN antwort_nachricht_id bigint REFERENCES nachricht (id)');
        DB::statement('ALTER TABLE betroffenenanfrage ADD CONSTRAINT betroffenenanfrage_antwort CHECK (antwort_nachricht_id IS NULL OR abgeschlossen_am IS NOT NULL)');
    }
};

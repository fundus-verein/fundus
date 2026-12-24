<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Vorabankündigung verweist auf ihre Nachricht (Fachkonzept 5.4.8, 8.3 Schritt 4).
 *
 * Die Vorabankündigung hält Betrag, Termin, Kanal und Text selbst fest (Migration 2026_11_19_230000);
 * mit dem Kommunikations-Kern entsteht dazu eine allgemeine Nachricht, die der Versand verschickt und
 * die im Kommunikationsverlauf der Person erscheint. Optional, weil frühere Vorabankündigungen und
 * solche im Portal keine Nachricht haben; je Nachricht höchstens eine Vorabankündigung.
 * Rechte und Protokoll gelten für die Tabelle schon; eine neue Spalte braucht keine eigenen.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE vorabankuendigung ADD COLUMN nachricht_id bigint UNIQUE REFERENCES nachricht (id)');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ein Kontoauszug findet sein Geldkonto über die IBAN (Fachkonzept 10.7 Schritt 1). Darum darf
 * eine IBAN an einem Tag nur zu einem Konto gehören. Konten ohne IBAN (Barkasse) bleiben erlaubt,
 * NULL zählt nicht als gleich. Tabelle, Protokoll und Rechte bleiben, wie sie sind.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE geldkonto_zustand ADD CONSTRAINT geldkonto_iban_eindeutig UNIQUE (iban, gueltig WITHOUT OVERLAPS)');
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gebühr der Bank aus dem Kontoauszug (Fachkonzept 8.4): Summe der Entgelte eines Postens (camt: Chrgs), falls
 * die Bank sie ausweist. Nur Vorschlag für die Weiterbelastung; der Betrag des Umsatzes bleibt, wie er ist.
 * Rechte und Protokoll der Tabelle bleiben.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE kontoumsatz ADD COLUMN bankgebuehr betrag CHECK (bankgebuehr > 0)');
    }
};

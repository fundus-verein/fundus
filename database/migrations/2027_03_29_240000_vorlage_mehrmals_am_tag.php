<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eine Vorlage lässt sich am selben Tag noch einmal ändern (25.11.2026, beim Abstimmen eines Textes): Bei gleichem Beginn
 * gilt die höhere Version. Jede Nachricht verweist weiter auf ihre Fassung, der Verlauf bleibt also eindeutig.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE vorlage_fassung DROP CONSTRAINT vorlage_fassung_beginn_eindeutig');
    }
};

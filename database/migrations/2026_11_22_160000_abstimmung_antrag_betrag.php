<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Abstimmung über einen Antrag (Fachkonzept 13.6): Der Gegenstand ist die Bewilligung eines
 * bestimmten Betrags. Liegt er unter dem beantragten, ist das Ergebnis bei Annahme eine
 * Teilbewilligung. Ohne Antrag gibt es keinen Betrag.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE abstimmung
              ADD COLUMN antrag_betrag numeric(12,2) CHECK (antrag_betrag IS NULL OR antrag_betrag > 0),
              ADD CONSTRAINT abstimmung_betrag_nur_mit_antrag CHECK (antrag_betrag IS NULL OR antrag_id IS NOT NULL)
        SQL);
    }
};

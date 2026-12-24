<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mehrheit und Beschlussfähigkeit je Gremium (Fachkonzept 12.3, 5.12): Satzung oder
 * Geschäftsordnung können für Vorstand, Beirat oder Arbeitskreis Verschiedenes vorsehen. Leer heißt:
 * Es gilt der Vereinsparameter (abstimmung.mehrheit, abstimmung.beschlussfaehigkeit_prozent).
 * Als Zustand des Gremiums gelten die Regeln ab einem Datum; eine Abstimmung hält die Regeln vom
 * Eröffnungstag fest (Momentaufnahme in `abstimmung`).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE gremium_zustand
              ADD COLUMN mehrheit text CHECK (mehrheit IN ('abgegeben', 'mitglieder', 'zwei_drittel', 'einstimmig')),
              ADD COLUMN beschlussfaehigkeit_prozent integer CHECK (beschlussfaehigkeit_prozent BETWEEN 1 AND 100)
        SQL);
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Einladung zur Mitgliederversammlung mit Platzhaltern für Ort, Zeit und Tagesordnung (Fachkonzept 14.1, 11.3).
 *
 * Eine Aussendung des Zwecks „Einladung zur Mitgliederversammlung“ darf sich auf eine Versammlung beziehen. Dann setzt
 * Fundus die Platzhalter {{versammlung_ort}}, {{versammlung_datum}}, {{tagesordnung}} u. a. mit den Werten dieser
 * Versammlung ein, und der Text der Einladung kann nicht von der Versammlung abweichen. Die Aussendung wird mit dem
 * Bezug angelegt und ändert ihn nie (die Anwendung darf `aussendung` nur anfügen). Mehrere Aussendungen dürfen sich
 * auf dieselbe Versammlung beziehen, zum Beispiel eine zweite, die Mitglieder ohne E-Mail per Brief nachlädt.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE aussendung ADD COLUMN versammlung_id bigint REFERENCES versammlung (id)');
        DB::statement("ALTER TABLE aussendung ADD CONSTRAINT aussendung_versammlung_nur_einladung
                       CHECK (versammlung_id IS NULL OR zweck = 'einladung_mv')");
    }
};

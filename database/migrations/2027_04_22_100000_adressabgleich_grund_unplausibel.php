<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Grund „hausnummer_unplausibel“ (Fachkonzept 18.7; 30.11.2026, Abgleichliste der Hauptinstallation): Die Straße
 * stimmt, die Hausnummer kann es so nicht geben, etwa „46028“ aus einem Excel-Datum. Anders als „hausnummer_fehlt“
 * (nur OpenStreetMap kennt das Haus nicht) gehört sie zu „zu klären“.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE adressabgleich_ergebnis
                DROP CONSTRAINT adressabgleich_ergebnis_grund_check,
                ADD CONSTRAINT adressabgleich_ergebnis_grund_check
                    CHECK (grund IN ('strasse_fehlt', 'hausnummer_fehlt', 'hausnummer_unplausibel', 'plz_passt_nicht',
                                     'ort_unbekannt', 'unvollstaendig', 'rand', 'ausserhalb'))
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE adressabgleich_ergebnis
                DROP CONSTRAINT adressabgleich_ergebnis_grund_check,
                ADD CONSTRAINT adressabgleich_ergebnis_grund_check
                    CHECK (grund IN ('strasse_fehlt', 'hausnummer_fehlt', 'plz_passt_nicht', 'ort_unbekannt', 'unvollstaendig',
                                     'rand', 'ausserhalb'))
            SQL);
    }
};

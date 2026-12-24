<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gründe für „nicht gefunden“ aus dem eigenen Adressverzeichnis (Fachkonzept 18.7, E-55; 30.11.2026).
 *
 * Neu: hausnummer_fehlt (Straße stimmt, das Haus kennt das Verzeichnis nicht) und plz_passt_nicht (Ort unbekannt, die
 * Postleitzahl gehört zu einem anderen Ort). „rand“ und „ausserhalb“ bleiben erlaubt, weil alte Läufe sie tragen und
 * Ergebnisse nicht umgeschrieben werden (Trigger adressabgleich_schuetzen).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE adressabgleich_ergebnis
                DROP CONSTRAINT adressabgleich_ergebnis_grund_check,
                ADD CONSTRAINT adressabgleich_ergebnis_grund_check
                    CHECK (grund IN ('strasse_fehlt', 'hausnummer_fehlt', 'plz_passt_nicht', 'ort_unbekannt', 'unvollstaendig',
                                     'rand', 'ausserhalb'))
            SQL);
    }

    public function down(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE adressabgleich_ergebnis
                DROP CONSTRAINT adressabgleich_ergebnis_grund_check,
                ADD CONSTRAINT adressabgleich_ergebnis_grund_check
                    CHECK (grund IN ('strasse_fehlt', 'rand', 'ausserhalb', 'ort_unbekannt', 'unvollstaendig'))
            SQL);
    }
};

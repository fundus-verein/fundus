<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Neues Recht „Eigenbeleg bestätigen“ (Fachkonzept 10.6, I63; Entscheidung 17.11.2026:
 * eigenes Recht, in der Rechtematrix frei vergebbar, statt „Auslagen freigeben“).
 *
 * Startwert wie „Auslagen freigeben“: Vorsitz, Stellvertretung, Vorstand und Kasse. Die zweite
 * Person ist nie die, die den Eigenbeleg angelegt hat; das prüft die Datenbank unabhängig vom
 * Recht (CHECK beleg_vier_augen).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'eigenbeleg_bestaetigen', 'Eigenbeleg bestätigen', 'schreiben', true,
                   'Finanzen', '4.3, 10.6', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'stellv_vorsitz', 'vorstand', 'kasse'] as $rolle) {
            DB::insert(
                "insert into rollenrecht (rolle, recht, gueltig) values (?, 'eigenbeleg_bestaetigen', daterange(null, null))",
                [$rolle],
            );
        }
    }
};

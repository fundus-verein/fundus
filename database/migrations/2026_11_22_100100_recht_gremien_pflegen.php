<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Neues Recht „Gremien und Ämter pflegen“ (Fachkonzept 4.3, 12.1): Gremien und Ämter anlegen,
 * Besetzungen und Wahl-Beschlüsse erfassen, die Checkliste nach der Wahl abhaken.
 *
 * Die Rechtematrix (4.3) nennt diese Zeile nicht. Startwert: Vorsitz, Stellvertretung und
 * Schriftführung, weil sie Wahlen protokollieren und die Registeranmeldung vorbereiten. Der Verein
 * kann das in der Rechtematrix ändern. Ansehen geht mit „Beschlüsse sehen“.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'gremien_pflegen', 'Gremien und Ämter pflegen', 'schreiben', true,
                   'Vorstand & Anträge', '4.3, 12.1', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'stellv_vorsitz', 'schriftfuehrung'] as $rolle) {
            DB::insert(
                "insert into rollenrecht (rolle, recht, gueltig) values (?, 'gremien_pflegen', daterange(null, null))",
                [$rolle],
            );
        }
    }
};

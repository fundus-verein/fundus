<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eigenes Recht, einzelnen Personen zu schreiben und Briefe zu drucken (Fachkonzept 4.3, 11.3; 25.11.2026). Bisher hing
 * beides an „Mitglied anlegen und ändern“ bzw. „Rundmail an alle“, und die Kasse konnte keinem Mitglied schreiben. Es bekommen
 * alle Rollen, die eines davon hatten (auch eigene Rollen des Vereins, mit derselben Gültigkeit), und die Kasse.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'nachricht_schreiben', 'Nachrichten an einzelne Personen schreiben, Briefe drucken', 'schreiben', true, r.bereich, '4.3, 11.3', (SELECT max(reihenfolge) + 1 FROM recht)
              FROM recht r WHERE r.schluessel = 'rundmail'
        SQL);
        DB::insert(<<<'SQL'
            INSERT INTO rolle_recht (rolle, recht, gueltig)
            SELECT rolle, 'nachricht_schreiben', unnest(range_agg(gueltig)) FROM rolle_recht
             WHERE recht IN ('mitglied_aendern', 'rundmail') AND rolle <> 'kasse' GROUP BY rolle
            UNION ALL
            SELECT 'kasse', 'nachricht_schreiben', daterange(null, null)
        SQL);
    }
};

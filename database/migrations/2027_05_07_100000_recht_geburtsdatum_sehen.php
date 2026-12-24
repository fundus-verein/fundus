<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eigenes Recht, das Geburtsdatum zu sehen (Fachkonzept 4.2, 4.3; 22.12.2026). Bisher sah und exportierte es jede Rolle
 * mit „Mitgliederliste sehen“, auch die Kassenprüfung, die es für ihre Aufgabe nicht braucht. Es bekommen alle Rollen, die
 * die Mitgliederliste sehen (auch eigene Rollen des Vereins, mit derselben Gültigkeit), außer der Kassenprüfung; dazu der
 * Datenschutz, der Auskünfte und Löschungen am Änderungsprotokoll prüft.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'geburtsdatum_sehen', 'Geburtsdatum und Alter von Personen sehen', r.art, true, r.bereich, '4.2, 4.3', (SELECT max(reihenfolge) + 1 FROM recht)
              FROM recht r WHERE r.schluessel = 'mitglieder_sehen'
        SQL);
        DB::insert(<<<'SQL'
            INSERT INTO rolle_recht (rolle, recht, gueltig)
            SELECT rolle, 'geburtsdatum_sehen', unnest(range_agg(gueltig)) FROM rolle_recht
             WHERE recht = 'mitglieder_sehen' AND rolle NOT IN ('kassenpruefung', 'datenschutz') GROUP BY rolle
            UNION ALL
            SELECT 'datenschutz', 'geburtsdatum_sehen', daterange(null, null)
        SQL);
    }
};

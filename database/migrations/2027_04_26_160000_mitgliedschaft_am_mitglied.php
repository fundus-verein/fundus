<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * mitgliedschaft_am() bekommt die Spalte `mitglied` (Analyse 2.12.2026).
 *
 * Fast jeder Aufrufer schrieb danach `where status in ('aktiv', 'ruhend')`, also die Regel „Mitglied ist, wer aktiv oder
 * ruhend ist“ (Fachkonzept 6.2) noch einmal selbst. Jetzt steht sie in der Funktion, wie schon in ist_mitglied().
 * Ein neuer Ausgabewert verlangt DROP und CREATE (CREATE OR REPLACE ändert keine Ergebnisspalten); nichts in der
 * Datenbank hängt von der Funktion ab.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            DROP FUNCTION mitgliedschaft_am(date);

            CREATE FUNCTION mitgliedschaft_am(p_stichtag date)
            RETURNS TABLE (mitgliedschaft_id bigint, partner_id bigint, mitgliedsnummer bigint, status text,
                           beendigungsgrund text, mitgliedsart_id bigint, mitglied boolean)
            LANGUAGE sql STABLE PARALLEL SAFE ROWS 1000
            AS $$
                SELECT m.id, m.partner_id, m.mitgliedsnummer, s.status, s.beendigungsgrund, a.mitgliedsart_id,
                       s.status IN ('aktiv', 'ruhend')
                  FROM fundus.mitgliedschaft m
                  JOIN fundus.mitgliedschaft_status s ON s.mitgliedschaft_id = m.id AND s.gueltig @> p_stichtag
                  LEFT JOIN fundus.mitgliedschaft_mitgliedsart a ON a.mitgliedschaft_id = m.id AND a.gueltig @> p_stichtag
            $$;

            COMMENT ON FUNCTION mitgliedschaft_am(date) IS 'Mitglieder: Mitgliedschaften mit Status und Mitgliedsart am Stichtag; mitglied = aktiv oder ruhend';
        SQL);

        DB::statement('GRANT EXECUTE ON FUNCTION mitgliedschaft_am(date) TO '.Rechte::ANWENDUNG);
    }
};

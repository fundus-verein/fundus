<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Stichtagsfunktionen für Mitgliedschaften (30.11.2026).
 *
 * Dieselben Fragen standen sinngemäß in vielen Abfragen: „Ist die Person am Stichtag Mitglied?“, „Welchen Status hat die
 * Mitgliedschaft am Stichtag?“, „Wann war der Eintritt, wann der Austritt?“. Jede Stelle schrieb den Join auf
 * mitgliedschaft_status selbst, mit kleinen Abweichungen (aktiv/ruhend, min oder nicht). Jetzt steht die Regel einmal
 * in der Datenbank; Abfragen rufen die Funktion.
 *
 * Bewusst normale SQL-Funktionen (LANGUAGE sql, STABLE), keine Materialized Views (Prüfung 30.11.2026): Sie sind immer
 * aktuell, nehmen den Stichtag als Parameter und werden vom Planer in die aufrufende Abfrage eingesetzt („inlining“),
 * kosten also nichts gegenüber dem ausgeschriebenen Join. Darum auch kein SET search_path wie bei den anderen Funktionen
 * (es verhindert das Einsetzen); die Tabellen stehen stattdessen mit Schema da, ein fremder search_path lenkt sie nicht um.
 * Kein SECURITY DEFINER: Sie lesen mit den Rechten des Aufrufers (fundus_app darf die Tabellen lesen).
 *
 *   ist_mitglied(partner, stichtag)      Mitglied heißt Status „aktiv“ oder „ruhend“ (Fachkonzept 6.2); „beantragt“ zählt nicht
 *   mitgliedschaft_am(stichtag)          je Mitgliedschaft mit Status am Stichtag: Nummer, Partner, Status, Grund, Mitgliedsart
 *   mitgliedschaft_eintritt(mitgliedschaft)   erster Tag „aktiv“ (Fachkonzept 6.3)
 *   mitgliedschaft_austritt(mitgliedschaft)   erster Tag „beendet“ (halboffen: Mitglied bis einschließlich Vortag, E-01)
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION ist_mitglied(p_partner_id bigint, p_stichtag date) RETURNS boolean
            LANGUAGE sql STABLE PARALLEL SAFE
            AS $$
                SELECT EXISTS (
                    SELECT FROM fundus.mitgliedschaft m
                      JOIN fundus.mitgliedschaft_status s ON s.mitgliedschaft_id = m.id AND s.gueltig @> p_stichtag
                     WHERE m.partner_id = p_partner_id AND s.status IN ('aktiv', 'ruhend'))
            $$;

            CREATE FUNCTION mitgliedschaft_am(p_stichtag date)
            RETURNS TABLE (mitgliedschaft_id bigint, partner_id bigint, mitgliedsnummer bigint, status text,
                           beendigungsgrund text, mitgliedsart_id bigint)
            LANGUAGE sql STABLE PARALLEL SAFE ROWS 1000
            AS $$
                SELECT m.id, m.partner_id, m.mitgliedsnummer, s.status, s.beendigungsgrund, a.mitgliedsart_id
                  FROM fundus.mitgliedschaft m
                  JOIN fundus.mitgliedschaft_status s ON s.mitgliedschaft_id = m.id AND s.gueltig @> p_stichtag
                  LEFT JOIN fundus.mitgliedschaft_mitgliedsart a ON a.mitgliedschaft_id = m.id AND a.gueltig @> p_stichtag
            $$;

            CREATE FUNCTION mitgliedschaft_eintritt(p_mitgliedschaft_id bigint) RETURNS date
            LANGUAGE sql STABLE PARALLEL SAFE
            AS $$
                SELECT min(lower(gueltig)) FROM fundus.mitgliedschaft_status WHERE mitgliedschaft_id = p_mitgliedschaft_id AND status = 'aktiv'
            $$;

            CREATE FUNCTION mitgliedschaft_austritt(p_mitgliedschaft_id bigint) RETURNS date
            LANGUAGE sql STABLE PARALLEL SAFE
            AS $$
                SELECT min(lower(gueltig)) FROM fundus.mitgliedschaft_status WHERE mitgliedschaft_id = p_mitgliedschaft_id AND status = 'beendet'
            $$;

            COMMENT ON FUNCTION ist_mitglied(bigint, date) IS 'Mitglieder: Ist der Partner am Stichtag Mitglied (Status aktiv oder ruhend)?';
            COMMENT ON FUNCTION mitgliedschaft_am(date) IS 'Mitglieder: Mitgliedschaften mit Status und Mitgliedsart am Stichtag';
            COMMENT ON FUNCTION mitgliedschaft_eintritt(bigint) IS 'Mitglieder: Eintritt = erster Tag mit Status aktiv';
            COMMENT ON FUNCTION mitgliedschaft_austritt(bigint) IS 'Mitglieder: Austritt = erster Tag mit Status beendet';
        SQL);

        foreach (['ist_mitglied(bigint, date)', 'mitgliedschaft_am(date)', 'mitgliedschaft_eintritt(bigint)', 'mitgliedschaft_austritt(bigint)'] as $funktion) {
            DB::statement("GRANT EXECUTE ON FUNCTION {$funktion} TO ".Rechte::ANWENDUNG);
        }
    }
};

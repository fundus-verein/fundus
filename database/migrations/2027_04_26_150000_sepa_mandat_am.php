<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mandate am Stichtag mit „nutzbar“ (Analyse 2.12.2026).
 *
 * Ob von einem Mandat an einem Tag eingezogen werden darf, braucht zwei Dinge: Status „aktiv“ und noch nicht verfallen
 * (36 Monate ohne Lastschrift, Fachkonzept 8.2). Der tägliche Lauf setzt verfallene Mandate auf „verfallen“, aber erst am
 * Verfallstag; für einen künftigen Einzugstermin oder vor dem Lauf zählt nur die Rechnung. Von fünf Stellen prüfte eine
 * beides. Jetzt steht die Regel einmal hier.
 *
 *   nutzbar = status 'aktiv' und Stichtag vor verfaellt_am
 *
 * Tabellenfunktion (E-53), eingebettet; sepa_mandat_verfaellt_am() bleibt die eine Quelle für den Verfallstag.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION sepa_mandat_am(p_stichtag date)
            RETURNS TABLE (sepa_mandat_id bigint, partner_id bigint, zweck text, mandatsreferenz text, erteilt_am date,
                           status text, bankverbindung_id bigint, verfaellt_am date, nutzbar boolean)
            LANGUAGE sql STABLE PARALLEL SAFE
            AS $$
                SELECT m.id, m.partner_id, m.zweck, m.mandatsreferenz, m.erteilt_am, z.status, z.bankverbindung_id, v.tag,
                       z.status = 'aktiv' AND p_stichtag < v.tag
                  FROM fundus.sepa_mandat m
                  JOIN fundus.sepa_mandat_zustand z ON z.sepa_mandat_id = m.id AND z.gueltig @> p_stichtag
                 CROSS JOIN LATERAL (SELECT fundus.sepa_mandat_verfaellt_am(m.id) AS tag) v
            $$;

            COMMENT ON FUNCTION sepa_mandat_am(date) IS 'Lastschrift: Mandate mit Stand am Stichtag; nutzbar = aktiv und nicht verfallen (8.2)';
        SQL);

        DB::statement('GRANT EXECUTE ON FUNCTION sepa_mandat_am(date) TO '.Rechte::ANWENDUNG);
    }
};

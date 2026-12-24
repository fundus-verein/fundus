<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Anschriften eines Partners zum Stichtag in fester Reihenfolge (Analyse 2.12.2026).
 *
 * „Welche Anschrift gilt?“ stand an 8 Stellen mit 4 Reihenfolgen: Listen zeigten die Wohnanschrift, Briefe gingen an die
 * Postanschrift, Rechnungen an die Rechnungsanschrift. 2.12.2026: Postanschrift zuerst, überall (auch Liste und
 * Zuwendungsbestätigung). Rechnungen nehmen weiter die Rechnungsanschrift zuerst (Zweck 'rechnung'), die Statistik
 * „Mitglieder nach Ort“ zählt, wo jemand wohnt (Zweck 'wohn').
 *
 *   rang 1 = die Anschrift, die gilt; danach die übrigen. Gleiche Art mehrfach: die neueste zuerst (wie die Kanalwahl).
 *
 * Tabellenfunktion statt skalarer Funktion (E-53): PostgreSQL bettet sie ein, auch mit der Fensterfunktion; mit
 * `… on a.rang = 1` bricht er nach der ersten Zeile ab (Run Condition). Kein SET search_path, Tabellen mit Schema.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION partner_anschrift(p_partner_id bigint, p_stichtag date, p_zweck text DEFAULT 'post')
            RETURNS TABLE (rang bigint, anschrift_id bigint, anschrift_zustand_id bigint, art text, c_o text, strasse text,
                           hausnummer text, adresszusatz text, plz text, ort text, land text)
            LANGUAGE sql STABLE PARALLEL SAFE ROWS 1
            AS $$
                SELECT row_number() OVER (ORDER BY array_position(
                           CASE p_zweck WHEN 'rechnung' THEN ARRAY['rechnungsanschrift', 'postanschrift', 'wohnanschrift']
                                        WHEN 'wohn' THEN ARRAY['wohnanschrift', 'postanschrift', 'rechnungsanschrift']
                                        ELSE ARRAY['postanschrift', 'wohnanschrift', 'rechnungsanschrift'] END, a.art), a.id DESC),
                       a.id, z.id, a.art, z.c_o, z.strasse, z.hausnummer, z.adresszusatz, z.plz, z.ort, z.land
                  FROM fundus.anschrift a
                  JOIN fundus.anschrift_zustand z ON z.anschrift_id = a.id AND z.gueltig @> p_stichtag
                 WHERE a.partner_id = p_partner_id
            $$;

            COMMENT ON FUNCTION partner_anschrift(bigint, date, text) IS 'Partner: Anschriften am Stichtag, rang 1 = die geltende (Post vor Wohn vor Rechnung; Zweck rechnung bzw. wohn: diese zuerst)';
        SQL);

        DB::statement('GRANT EXECUTE ON FUNCTION partner_anschrift(bigint, date, text) TO '.Rechte::ANWENDUNG);
    }
};

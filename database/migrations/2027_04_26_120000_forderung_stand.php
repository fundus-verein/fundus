<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Stand einer Forderung an einer Stelle (Analyse 2.12.2026).
 *
 * „Wie viel ist von der Forderung noch offen?“ stand an 18 Stellen ausgeschrieben, mit drei Regeln zur Ausbuchung:
 * abziehen (Mitgliedskonto), ganz ausblenden (Mahnung, Startseite) oder übersehen (Brief, Lastschriftlauf). Die Regel
 * steht jetzt einmal hier (2.12.2026, Fachkonzept 7.10):
 *
 *   - Eine wirksame Ausbuchung (ohne Zweitfreigabe, mit Beschluss oder freigegeben) mindert den offenen Betrag.
 *   - Eine wartende Ausbuchung mindert ihn noch nicht; Mahnung und Lastschrift lassen die Forderung aber liegen
 *     (Spalte `ausbuchung` = 'wartet').
 *
 * Bewusst eine normale Sicht, keine Materialized View (E-53) und keine skalare Funktion: Eine Sicht bettet PostgreSQL
 * immer in die Abfrage ein; Spalten, die die Abfrage nicht liest, rechnet er nicht aus. Eine skalare SQL-Funktion mit
 * Unterabfrage läuft dagegen je Zeile als Blackbox (gemessen 2.12.2026: 191 statt 51 ms für 20.000 Forderungen).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE VIEW forderung_stand AS
            SELECT f.id AS forderung_id,
                   g.summe AS gutgeschrieben,
                   z.summe AS gezahlt,
                   CASE WHEN a.stand = 'wirksam' THEN a.betrag ELSE 0 END AS ausgebucht,
                   a.stand AS ausbuchung,
                   f.betrag - g.summe - z.summe AS offen_vor_ausbuchung,
                   f.betrag - g.summe - z.summe - CASE WHEN a.stand = 'wirksam' THEN a.betrag ELSE 0 END AS offen,
                   (SELECT fundus.lastschriftlauf_status(p.lastschriftlauf_id)
                      FROM fundus.lastschriftlauf_position p
                     WHERE p.forderung_id = f.id AND fundus.lastschriftposition_bindet(p.id)
                       AND fundus.lastschriftlauf_status(p.lastschriftlauf_id) IN ('erstellt', 'freigegeben', 'datei_erzeugt', 'eingereicht')
                     LIMIT 1) AS laufstatus
              FROM fundus.forderung f
             CROSS JOIN LATERAL (SELECT coalesce(sum(x.betrag::numeric), 0) AS summe
                                   FROM fundus.gutschrift x WHERE x.forderung_id = f.id) g
             CROSS JOIN LATERAL (SELECT coalesce(sum(x.betrag::numeric), 0) AS summe
                                   FROM fundus.zahlung x WHERE x.forderung_id = f.id AND x.aufgehoben_am IS NULL) z
             -- Höchstens eine Ausbuchung je Forderung ist nicht abgelehnt (Trigger ausbuchung_pruefen); Stand wie ausbuchung_stand()
              LEFT JOIN LATERAL (SELECT x.betrag::numeric AS betrag,
                                        CASE WHEN x.ohne_zweitfreigabe OR x.beschluss_id IS NOT NULL OR x.entscheidung = 'freigegeben' THEN 'wirksam'
                                             ELSE 'wartet' END AS stand
                                   FROM fundus.ausbuchung x
                                  WHERE x.forderung_id = f.id AND x.entscheidung IS DISTINCT FROM 'abgelehnt'
                                  LIMIT 1) a ON true;

            COMMENT ON VIEW forderung_stand IS 'Beiträge: offener Betrag je Forderung nach Gutschriften, Zahlungen und wirksamer Ausbuchung, dazu Stand der Ausbuchung und laufender Lastschriftlauf';
        SQL);

        Rechte::lesen('forderung_stand');
    }
};

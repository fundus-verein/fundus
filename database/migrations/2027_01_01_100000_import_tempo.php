<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tempo des Altdatenimports (Fachkonzept 6.5; gemessen am 18.11.2026 mit 1.000 erfundenen Mitgliedern: 150 s, danach 72 s).
 *
 * Der Import läuft in einer einzigen Transaktion. Darin kennt die Datenbank die neuen Zeilen nicht in ihrer
 * Planerstatistik (die schreibt erst ANALYZE, und Autovacuum sieht Uncommittetes nicht). Sie plant die
 * Prüfregeln dann für „fast leere“ Tabellen und sucht mit jeder Zeile länger. Zwei Maßnahmen:
 *
 *   - bankverbindung (partner_id): Die Dubletten-Prüfung der IBAN (Bankverbindungen::nichtDoppelt) liest bei
 *     jedem Mandat die Bankverbindungen eines Partners und durchsuchte bisher die ganze Tabelle.
 *   - import_statistik_aktualisieren(): analysiert genau die Tabellen, die der Import beschreibt und deren
 *     Prüfregeln dabei lesen. Die Funktion hat keine Parameter, ändert keine Daten und gehört dem Eigentümer
 *     (SECURITY DEFINER), weil die Anwendung selbst kein ANALYZE darf (E-06, E-23). Der Import ruft sie alle
 *     100 Zeilen auf. Am Änderungsprotokoll und an den Prüfregeln ändert sich nichts.
 *
 * Rechte (E-23) ändern sich nicht: Es kommen keine Tabellen dazu.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE INDEX bankverbindung_partner_id_index ON bankverbindung (partner_id)');

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION import_statistik_aktualisieren() RETURNS void
            LANGUAGE plpgsql SECURITY DEFINER
            SET search_path = fundus, public
            AS $$
            BEGIN
                ANALYZE mitgliedschaft;
                ANALYZE mitgliedschaftsstatus;
                ANALYZE bankverbindung;
                ANALYZE bankverbindung_zustand;
            END
            $$;

            REVOKE ALL ON FUNCTION import_statistik_aktualisieren() FROM PUBLIC;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION import_statistik_aktualisieren() TO '.Rechte::ANWENDUNG);
    }
};

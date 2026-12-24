<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Dokumente als „Anlage zu“ einer Buchung, ohne Beleg zu sein (Fachkonzept 11.7; 23.11.2026, Entscheidung
 * „Ja, als ‚Anlage zu‘ Buchung“): Schriftwechsel, Vereinbarungen oder Fotos zu einer Zahlung gehören zur Buchung,
 * bekommen aber keine Belegnummer und zählen nicht für das Festschreiben (I18). Belege hängen weiter über
 * `belegverknuepfung` an Buchungen.
 *
 *   dokumentbezug.buchung_id   neues Ziel des Dokumentbezugs
 *
 * Der Bezug ändert die Buchung nicht; darum geht er auch an einer festgeschriebenen Buchung (G5 betrifft die Buchung
 * und ihre Zeilen, nicht die Tabelle dokumentbezug). Rechte und Änderungsprotokoll hat dokumentbezug schon.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE dokumentbezug ADD COLUMN buchung_id bigint REFERENCES buchung (id)');
        DB::statement('ALTER TABLE dokumentbezug ADD CONSTRAINT dokumentbezug_dokument_id_buchung_id_key UNIQUE (dokument_id, buchung_id)');
        // Die Buchungsansicht sucht die Anlagen einer Buchung
        DB::statement('CREATE INDEX dokumentbezug_buchung_id_index ON dokumentbezug (buchung_id)');

        // Regel „genau ein Ziel“ aus der bestehenden Fassung erweitern (wie Inventar und Antrag), damit Ziele
        // anderer Migrationen erhalten bleiben
        $bisher = (string) DB::scalar(
            "select pg_get_constraintdef(oid) from pg_constraint where conname = 'dokumentbezug_genau_ein_ziel' and conrelid = 'dokumentbezug'::regclass",
        );
        $neu = preg_replace('/num_nonnulls\((.*?)\)\s*=\s*1/', 'num_nonnulls($1, buchung_id) = 1', $bisher, 1, $anzahl);
        if ($anzahl !== 1) {
            throw new RuntimeException("Regel dokumentbezug_genau_ein_ziel hat eine unerwartete Form: {$bisher}");
        }
        DB::statement('ALTER TABLE dokumentbezug DROP CONSTRAINT dokumentbezug_genau_ein_ziel');
        DB::statement("ALTER TABLE dokumentbezug ADD CONSTRAINT dokumentbezug_genau_ein_ziel {$neu}");
    }
};

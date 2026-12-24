<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Freigabeprüfung der externen Ablage (Fachkonzept 18.5, 25.11.2026): Fundus liest täglich und auf Knopfdruck,
 * welche Rechte das Ablagekonto an jedem Ziel hat, und meldet falsche Freigaben. Nur lesend: keine Testdatei, nichts
 * wird auf dem Ziel angelegt, geändert oder gelöscht.
 *
 *   ablage_pruefung   ein Ergebnis je Ziel und Prüfung (ok, Hinweis, falsch, nicht prüfbar, nicht erreichbar)
 *
 * Betriebstabelle ohne Änderungsprotokoll wie ablage_lauf: keine Fachdaten, keine Pfade, keine Namen. Nur anfügen;
 * die Oberfläche zeigt je Ziel das jüngste Ergebnis.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE ablage_pruefung (
                id         bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art        text        NOT NULL CHECK (art IN ('dokumente', 'export', 'import')),
                zeitpunkt  timestamptz NOT NULL DEFAULT now(),
                ergebnis   text        NOT NULL CHECK (ergebnis IN ('ok', 'hinweis', 'falsch', 'nicht_pruefbar', 'nicht_erreichbar')),
                -- gelesene Rechte in Worten, z. B. „Lesen, Erstellen“; leer, wenn das Ziel keine Rechte meldet
                rechte     text,
                meldung    text        NOT NULL CHECK (btrim(meldung) <> '')
            );
            COMMENT ON TABLE ablage_pruefung IS 'Verwaltung: Ergebnis der Freigabeprüfung je Ablageziel (18.5, nur lesend)';
        SQL);
        Rechte::anfuegen('ablage_pruefung');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS ablage_pruefung');
    }
};

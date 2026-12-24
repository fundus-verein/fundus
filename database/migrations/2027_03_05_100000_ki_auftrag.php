<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * KI-Aufträge je Dokument (Fachkonzept 11.9; 23.11.2026).
 *
 * Jedes Lesen mit dem Sprachmodell, ob über den Knopf „Mit KI auslesen“ oder durch den Zeitplan, bekommt eine Zeile:
 * wartet → läuft → fertig, fehler oder nichts (es gab beim Start nichts mehr zu lesen). Daraus zeigt die Dokumentliste
 * die Spalte „KI“ (Platz in der Warteschlange, geschätzter Balken aus der Dauer der letzten Läufe, Fehlermeldung) und
 * das Abzeichen „neu“ (gesehen_am leer, 23.11.2026 Entscheidung: bis irgendwer das Dokument öffnet).
 *
 * Warum eine eigene Tabelle: Die Vorschlagstabellen (eingangserkennung, belegvorschlag, aufnahmevorschlag) entstehen erst,
 * wenn das Lesen beginnt; „wartet“ und ein Absturz mitten im Lesen (Speicher, Neustart) wären sonst unsichtbar.
 *
 * Kein Änderungsprotokoll: Die Tabelle ist ein Arbeitsstand wie die Warteschlange `jobs`, keine Stamm-, Beziehungs- oder
 * Katalogtabelle; sie ändert keine Fachdaten, und der Vorschlag selbst ist in seiner Tabelle protokolliert. Sie enthält
 * keine gelesenen Inhalte, nur Zeiten und eine technische Fehlermeldung.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE ki_auftrag (
                id             bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                dokument_id    bigint      NOT NULL REFERENCES dokument (id) ON DELETE CASCADE,
                -- knopf: „Mit KI auslesen“; zeitplan: der minütliche Lauf im Hintergrund
                anlass         text        NOT NULL CHECK (anlass IN ('knopf', 'zeitplan')),
                status         text        NOT NULL CHECK (status IN ('wartet', 'laeuft', 'fertig', 'fehler', 'nichts')),
                angefordert_am timestamptz NOT NULL DEFAULT now(),
                begonnen_am    timestamptz,
                beendet_am     timestamptz,
                fehler         text,
                -- wann jemand das Dokument nach diesem Lauf geöffnet hat; leer = Vorschlag „neu“
                gesehen_am     timestamptz,
                CONSTRAINT ki_auftrag_ablauf CHECK (
                    (status = 'wartet' AND begonnen_am IS NULL AND beendet_am IS NULL)
                    OR (status = 'laeuft' AND begonnen_am IS NOT NULL AND beendet_am IS NULL)
                    OR (status IN ('fertig', 'fehler', 'nichts') AND beendet_am IS NOT NULL)),
                CONSTRAINT ki_auftrag_fehler CHECK ((status = 'fehler') = (fehler IS NOT NULL))
            )
        SQL);
        // Die Liste sucht je Dokument den jüngsten Auftrag (Integrität nicht berührt, aber jede Zeile der Dokumentliste fragt)
        DB::statement('CREATE INDEX ki_auftrag_dokument_index ON ki_auftrag (dokument_id, id DESC)');

        // Lesen, anfügen, Stand fortschreiben; gelöscht wird nur mit dem Dokument (Fremdschlüssel)
        Rechte::anfuegen('ki_auftrag');
        DB::statement('GRANT UPDATE (status, begonnen_am, beendet_am, fehler, gesehen_am) ON ki_auftrag TO '.Rechte::ANWENDUNG);
    }

    public function down(): void
    {
        DB::statement('DROP TABLE ki_auftrag');
    }
};

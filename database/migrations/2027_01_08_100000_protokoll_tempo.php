<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Der Protokoll-Trigger sucht den letzten Kettenwert immer über den Index (Fachkonzept 6.5, E-05).
 *
 * `protokolliere()` holt bei jeder Änderung den letzten Eintrag mit `ORDER BY lfd_nr DESC LIMIT 1`. Hält die
 * Planerstatistik `aenderungsprotokoll` für leer (Autovacuum direkt nach dem Aufsetzen oder Zurücksetzen),
 * wählt PostgreSQL statt des Primärschlüssels „ganze Tabelle lesen und sortieren“, und PL/pgSQL behält diesen
 * Plan für die ganze Sitzung. In der einen Transaktion des Altdatenimports wächst das Protokoll, ohne dass die
 * Statistik es sieht: Jeder INSERT liest dann das ganze Protokoll, jedes Päckchen wird langsamer (Release-Test-VM
 * 19.11.2026: rund 90 ms je INSERT; nachgestellt mit 15.000 Einträgen: 0,05 ms → 1,07 ms, mit dieser Migration
 * konstant 0,05 ms).
 *
 * `SET enable_seqscan = off` gilt nur während des Triggers. Inhalt, Hash-Kette und Rechte ändern sich nicht.
 * Wer `protokolliere()` künftig mit CREATE OR REPLACE neu anlegt, muss die Einstellung wieder setzen;
 * AenderungsprotokollTest prüft das.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER FUNCTION protokolliere() SET enable_seqscan = off');
    }
};

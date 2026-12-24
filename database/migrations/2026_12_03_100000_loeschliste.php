<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Löschliste (Fachkonzept 17.4, I68), erster Schritt: nur anzeigen, nichts löschen.
 *
 * Neue Aufbewahrungsklasse für nicht angenommene Aufnahmeanträge (17.4 Nr. 1: 6 Monate ab Ablehnung).
 * Dafür kennt die Spalte „beginn“ zusätzlich „Ereignis“ (die Frist läuft ab dem fachlichen Ereignis,
 * hier der Ablehnung, nicht ab Jahresende oder Eingang). Die Frist steht im Katalog, nicht im Code.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE aufbewahrungsklasse DROP CONSTRAINT aufbewahrungsklasse_beginn_check');
        DB::statement("ALTER TABLE aufbewahrungsklasse ADD CONSTRAINT aufbewahrungsklasse_beginn_check
            CHECK (beginn IN ('Ende des Kalenderjahres', 'Eingang', 'Ereignis'))");

        DB::insert(
            'insert into aufbewahrungsklasse (schluessel, bezeichnung, frist_monate, beginn, grundlage) values (?, ?, ?, ?, ?)',
            ['aufnahmeantrag', 'Nicht angenommene Aufnahmeanträge', 6, 'Ereignis', 'Fachkonzept 17.4; Beginn: Ablehnung'],
        );
    }
};

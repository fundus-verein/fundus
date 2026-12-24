<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Wie oft die Seite hinter dem Code auf Briefen geöffnet wurde (Fachkonzept 11.4, 16; 25.11.2026: nur die Anzahl). Eine
 * Zahl je Jahr, ohne Person, Brief und Zeitpunkt. Bewusst ohne Änderungsprotokoll: Dort stünde der Zeitpunkt jedes Aufrufs,
 * und aus ihm ließe sich auf die Person schließen.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE umstellcode_aufruf (
                jahr   integer PRIMARY KEY CHECK (jahr BETWEEN 2020 AND 2200),
                anzahl integer NOT NULL CHECK (anzahl >= 0)
            );
            COMMENT ON TABLE umstellcode_aufruf IS 'Kommunikation: Zahl der Aufrufe der Seite hinter dem Code auf Briefen je Jahr, ohne Personenbezug';
        SQL);
        Rechte::fortfuehren('umstellcode_aufruf');
    }
};

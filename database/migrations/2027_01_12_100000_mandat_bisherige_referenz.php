<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mandatsänderung: bisherige Mandatsreferenz am Mandat (Fachkonzept 6.5, 8.2; 19.11.2026).
 *
 * Steht eine Mandatsreferenz im Altsystem doppelt, vergibt der Altdatenimport dem zweiten Mandat eine neue
 * Referenz. Für den Zahler ist das eine Mandatsänderung: Die neue Referenz wird ihm mit der nächsten
 * Vorabankündigung mitgeteilt, zusammen mit der bisherigen. Damit die Ankündigung das weiß, steht die bisherige
 * Referenz am Mandat. Sie ist wie die Referenz selbst Teil des unveränderlichen Ankers.
 *
 * Die Spalte gehört zur bestehenden Tabelle: Protokoll und Rechte (schreiben) gelten schon.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE sepa_mandat ADD COLUMN bisherige_mandatsreferenz text
                CONSTRAINT sepa_mandat_bisherige_referenz CHECK (
                    bisherige_mandatsreferenz ~ '^[A-Za-z0-9+?/:().,'' -]{1,35}$'
                    AND btrim(bisherige_mandatsreferenz) = bisherige_mandatsreferenz
                    AND bisherige_mandatsreferenz <> mandatsreferenz)
            SQL);
    }
};

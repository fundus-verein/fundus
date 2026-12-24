<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zielgruppe „Gruppe“ für Veranstaltungen (Fachkonzept 14.2, 5.4.1): z. B. ein Arbeitseinsatz nur für
 * den Helferpool. Manuelle und regelbasierte Gruppen sind gleich erlaubt; wer gemeint ist, ergibt
 * sich am Tag der Veranstaltung (Gruppen::mitgliederAm).
 *
 * Rechte und Protokoll von veranstaltung_zustand gelten schon; die neue Spalte erbt sie.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE veranstaltung_zustand DROP CONSTRAINT veranstaltung_zustand_zielgruppe_check');
        DB::statement(<<<'SQL'
            ALTER TABLE veranstaltung_zustand
                ADD COLUMN gruppe_id bigint REFERENCES gruppe (id),
                ADD CONSTRAINT veranstaltung_zustand_zielgruppe_check CHECK (zielgruppe IN ('oeffentlich', 'mitglieder', 'gruppe')),
                ADD CONSTRAINT veranstaltung_gruppe_nur_bei_zielgruppe_gruppe CHECK ((zielgruppe = 'gruppe') = (gruppe_id IS NOT NULL))
        SQL);
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nacherfassung der Übergangszeit 2027 (Fachkonzept 10.8 Schritt 3, E-19): Jede Buchung, die aus
 * der Excel-Tabelle übernommen wird, merkt sich ihre Belegnummer aus der Tabelle. Die Belege
 * selbst verknüpft die Kasse später von Hand (Entscheidung 17.11.2026); über die Nummer
 * findet sie die Buchung.
 *
 * Je Geschäftsjahr wird eine Belegnummer nur einmal nacherfasst. Damit darf dieselbe Tabelle
 * beliebig oft eingelesen werden: Schon übernommene Belege werden übersprungen. Die Nummer ändert
 * sich nie. Tabelle, Protokoll und Rechte (schreiben) bleiben, wie sie sind.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE buchung
                ADD COLUMN nacherfasst_belegnummer text CHECK (btrim(nacherfasst_belegnummer) <> ''),
                ADD CONSTRAINT buchung_einmal_nacherfasst UNIQUE (geschaeftsjahr_id, nacherfasst_belegnummer)
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION buchung_nacherfassung_fest() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.nacherfasst_belegnummer IS DISTINCT FROM OLD.nacherfasst_belegnummer THEN
                    RAISE EXCEPTION 'Die Belegnummer aus der Nacherfassung ändert sich nie.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER buchung_nacherfassung_fest
                BEFORE UPDATE OF nacherfasst_belegnummer ON buchung
                FOR EACH ROW EXECUTE FUNCTION buchung_nacherfassung_fest();
        SQL);
    }
};

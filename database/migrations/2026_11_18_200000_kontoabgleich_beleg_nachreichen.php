<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kassenzählprotokoll nachreichen (Fachkonzept 10.6, 10.7; Entscheidung 18.11.2026: erst
 * erfassen, dann drucken, Scan nachreichen). Ein Abgleich bleibt unveränderlich; einzig der
 * Beleg darf genau einmal nachgetragen werden, solange noch keiner da ist. Alles andere an der
 * Zeile weist der Trigger ab, und die Anwendung darf nur diese eine Spalte ändern.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION kontoabgleich_beleg_nachreichen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Ein Abgleich wird nie gelöscht; ein falscher wird durch einen neuen ersetzt.' USING ERRCODE = 'check_violation';
                END IF;
                -- differenz ist eine berechnete Spalte und in NEW vor dem Speichern noch leer
                IF OLD.beleg_id IS NOT NULL OR NEW.beleg_id IS NULL
                   OR (to_jsonb(NEW) - 'beleg_id' - 'differenz') IS DISTINCT FROM (to_jsonb(OLD) - 'beleg_id' - 'differenz') THEN
                    RAISE EXCEPTION 'Ein Abgleich ändert sich nie; nachtragen lässt sich nur ein fehlender Beleg, und das einmal.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER kontoabgleich_beleg_nachreichen
                BEFORE UPDATE OR DELETE ON kontoabgleich
                FOR EACH ROW EXECUTE FUNCTION kontoabgleich_beleg_nachreichen();
        SQL);

        DB::statement('GRANT UPDATE (beleg_id) ON kontoabgleich TO '.Rechte::ANWENDUNG);
    }
};

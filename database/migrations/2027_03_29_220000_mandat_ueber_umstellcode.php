<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mandat über den Code im Brief (Fachkonzept 11.4, 8.2; 25.11.2026): Ein Antrag kommt aus dem Portalkonto oder über
 * den Einmalcode eines Briefs an dieselbe Person. Anträge über den Code prüft immer die Verwaltung.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE bankverbindung_aenderung ALTER COLUMN konto_id DROP NOT NULL;
            ALTER TABLE bankverbindung_aenderung ADD COLUMN umstellcode_id bigint REFERENCES umstellcode (id);
            ALTER TABLE bankverbindung_aenderung ADD CONSTRAINT bankverbindung_aenderung_herkunft CHECK (num_nonnulls(konto_id, umstellcode_id) = 1);
            ALTER TABLE bankverbindung_aenderung ADD CONSTRAINT bankverbindung_aenderung_code_geprueft CHECK (umstellcode_id IS NULL OR status = 'offen' OR erledigt_von IS NOT NULL);

            CREATE FUNCTION bankverbindung_aenderung_code_pruefen() RETURNS trigger LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.umstellcode_id IS DISTINCT FROM OLD.umstellcode_id THEN
                    RAISE EXCEPTION 'Ein Antrag auf eine neue Bankverbindung wird nicht nachträglich geändert.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.umstellcode_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM umstellcode c WHERE c.id = NEW.umstellcode_id AND c.partner_id = NEW.partner_id) THEN
                    RAISE EXCEPTION 'Der Code gehört zu einer anderen Person.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER bankverbindung_aenderung_code BEFORE INSERT OR UPDATE ON bankverbindung_aenderung
                FOR EACH ROW EXECUTE FUNCTION bankverbindung_aenderung_code_pruefen();
        SQL);
    }
};

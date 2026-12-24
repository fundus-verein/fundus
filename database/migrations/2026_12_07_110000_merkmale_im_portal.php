<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Freie Merkmale im Mitgliederportal pflegen (Fachkonzept 15.2: „Freie Merkmale pflegen, soweit der Verein sie
 * dafür freigegeben hat“; 5.4.1 Merkmalsdefinition „im Portal pflegbar“).
 *
 * Schreibt die Anwendung mit Quelle „Portal“ (Kontext::vorgang), prüft die Datenbank zusätzlich zum Dienst:
 *   - Die Definition ist am ersten Tag des Werts im Portal pflegbar (`im_portal`).
 *   - Der Wert gehört der angemeldeten Person: Das Konto aus dem Kontext (`benutzer_id`) ist heute dem Partner
 *     zugeordnet (konto_partner), bzw. bei einem Merkmal der Mitgliedschaft deren Partner.
 * So kann auch ein Fehler im Portal-Code weder fremde Daten noch gesperrte Merkmale ändern.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION merkmalswert_portal() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                z        merkmalswert_zustand;
                v_partner bigint;
                v_def    bigint;
            BEGIN
                IF fundus_kontext('quelle') IS DISTINCT FROM 'Portal' THEN
                    RETURN coalesce(NEW, OLD);
                END IF;
                z := CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;

                SELECT coalesce(w.partner_id, m.partner_id), w.merkmalsdefinition_id
                  INTO v_partner, v_def
                  FROM merkmalswert w
                  LEFT JOIN mitgliedschaft m ON m.id = w.mitgliedschaft_id
                 WHERE w.id = z.merkmalswert_id;

                IF NOT EXISTS (SELECT 1 FROM konto_partner k
                                WHERE k.user_id = fundus_kontext('benutzer_id')::bigint
                                  AND k.partner_id = v_partner AND k.gueltig @> current_date) THEN
                    RAISE EXCEPTION 'Im Portal lassen sich nur die eigenen Angaben ändern.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM merkmalsdefinition_zustand d
                                WHERE d.merkmalsdefinition_id = v_def AND d.im_portal
                                  AND d.gueltig @> greatest(lower(z.gueltig), current_date)) THEN
                    RAISE EXCEPTION 'Dieses Merkmal ist im Portal nicht pflegbar.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN coalesce(NEW, OLD);
            END
            $$;

            CREATE TRIGGER merkmalswert_portal
                BEFORE INSERT OR UPDATE OR DELETE ON merkmalswert_zustand
                FOR EACH ROW EXECUTE FUNCTION merkmalswert_portal();
        SQL);
    }
};

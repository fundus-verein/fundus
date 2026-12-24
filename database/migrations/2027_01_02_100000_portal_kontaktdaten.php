<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Anschrift und E-Mail-Adresse im Mitgliederportal selbst ändern (Fachkonzept 15.2: „Änderungen (Adresse,
 * E-Mail, Telefon) direkt“).
 *
 * Schreibt die Anwendung mit Quelle „Portal“ (Kontext::vorgang), prüft die Datenbank zusätzlich zum Dienst:
 *   - Die Daten gehören der angemeldeten Person: Das Konto aus dem Kontext (`benutzer_id`) ist heute dem Partner
 *     zugeordnet (konto_partner).
 *   - Das Portal ändert nur nach vorn: Ein neuer Zustand beginnt frühestens heute, ein bestehender wird höchstens
 *     verkürzt (nie vor heute) oder nach vorn verlängert, nie rückwirkend umgeschrieben (Fachkonzept 15.2, 3.8).
 *   - Die Anker (anschrift, email_adresse) legt das Portal nur an, es ändert oder löscht sie nie.
 * So kann auch ein Fehler im Portal-Code weder fremde Daten noch die Geschichte verändern. Ohne Quelle „Portal“
 * tut der Trigger nichts.
 *
 * Gleiche Bauart wie merkmalswert_portal (2026_12_07_110000).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION portal_nur_eigene_kontaktdaten() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                r         record;
                v_partner bigint;
            BEGIN
                IF fundus_kontext('quelle') IS DISTINCT FROM 'Portal' THEN
                    RETURN coalesce(NEW, OLD);
                END IF;
                r := CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;

                IF TG_TABLE_NAME IN ('anschrift', 'email_adresse') THEN
                    v_partner := r.partner_id;
                    IF TG_OP <> 'INSERT' THEN
                        RAISE EXCEPTION 'Im Portal lassen sich bestehende Einträge nicht ändern oder löschen.' USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF TG_TABLE_NAME = 'anschrift_zustand' THEN
                    SELECT partner_id INTO v_partner FROM anschrift WHERE id = r.anschrift_id;
                ELSE
                    SELECT partner_id INTO v_partner FROM email_adresse WHERE id = r.email_adresse_id;
                END IF;

                IF NOT EXISTS (SELECT 1 FROM konto_partner k
                                WHERE k.user_id = fundus_kontext('benutzer_id')::bigint
                                  AND k.partner_id = v_partner AND k.gueltig @> current_date) THEN
                    RAISE EXCEPTION 'Im Portal lassen sich nur die eigenen Angaben ändern.' USING ERRCODE = 'check_violation';
                END IF;

                IF TG_TABLE_NAME IN ('anschrift_zustand', 'email_adresse_zustand') THEN
                    IF TG_OP = 'INSERT' AND lower(NEW.gueltig) < current_date THEN
                        RAISE EXCEPTION 'Im Portal gilt eine Änderung frühestens ab heute.' USING ERRCODE = 'check_violation';
                    ELSIF TG_OP = 'DELETE' AND lower(OLD.gueltig) < current_date THEN
                        RAISE EXCEPTION 'Im Portal lässt sich die Vergangenheit nicht ändern.' USING ERRCODE = 'check_violation';
                    ELSIF TG_OP = 'UPDATE' AND ((lower(NEW.gueltig) IS DISTINCT FROM lower(OLD.gueltig) AND lower(NEW.gueltig) < current_date)
                                                OR upper(NEW.gueltig) < current_date) THEN
                        RAISE EXCEPTION 'Im Portal lässt sich die Vergangenheit nicht ändern.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN coalesce(NEW, OLD);
            END
            $$;
        SQL);

        foreach (['anschrift', 'anschrift_zustand', 'email_adresse', 'email_adresse_zustand'] as $tabelle) {
            DB::statement("CREATE TRIGGER {$tabelle}_portal BEFORE INSERT OR UPDATE OR DELETE ON {$tabelle}
                           FOR EACH ROW EXECUTE FUNCTION portal_nur_eigene_kontaktdaten()");
        }
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ein Amt hat nur, wer Mitglied ist (Entscheidung 18.11.2026: gilt für jedes Amt in jedem
 * Gremium). Am ersten Tag einer Besetzung muss die Person eine aktive Mitgliedschaft haben; das prüft
 * die Datenbank beim Anlegen und wenn sich Beginn oder Person ändern.
 *
 * Endet die Mitgliedschaft später, bleibt die Besetzung bestehen (eine Kündigung darf nicht an einem
 * Amt scheitern). Fundus zeigt das auf der Startseite als „Amtsträger ohne Mitgliedschaft“, bis das
 * Amt beendet ist. Bestehende Besetzungen prüft die Regel nicht rückwirkend.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_amt_mitgliedschaft() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'UPDATE' AND NEW.partner_id = OLD.partner_id AND lower(NEW.gueltig) = lower(OLD.gueltig) THEN
                    RETURN NEW;
                END IF;
                IF NOT EXISTS (SELECT 1 FROM mitgliedschaft m JOIN mitgliedschaftsstatus s ON s.mitgliedschaft_id = m.id
                                WHERE m.partner_id = NEW.partner_id AND s.status = 'aktiv' AND s.gueltig @> lower(NEW.gueltig)) THEN
                    RAISE EXCEPTION 'Ein Amt hat nur, wer am % aktives Mitglied ist.', to_char(lower(NEW.gueltig), 'DD.MM.YYYY')
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER amtsbesetzung_nur_mitglieder BEFORE INSERT OR UPDATE ON amtsbesetzung
                FOR EACH ROW EXECUTE FUNCTION pruefe_amt_mitgliedschaft();
        SQL);
    }
};

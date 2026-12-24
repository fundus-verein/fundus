<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Beitragsvereinbarung „zahlt über“ SEPA-Mandat (Fachkonzept 5.4.3, 8.2).
 *
 * Neue Spalte sepa_mandat_id im Zustand, nur bei Zahlweise Lastschrift. Sie darf leer bleiben:
 * „Lastschrift ohne Mandat“ ist ein Klärungsfall, den die Vorschau des Beitragslaufs meldet (7.4),
 * kein Grund, die Vereinbarung abzulehnen. Ob das Mandat am Stichtag aktiv ist, prüft ebenfalls
 * erst der Lauf, weil sich der Status später ändert (Sperre, Widerruf).
 *
 * Hart in der Datenbank (Trigger beitragsvereinbarung_mandat_pruefen):
 *   - das Mandat gehört dem Zahler (abweichender Zahler, sonst das Mitglied selbst),
 *   - es ist ein Mandat für Mitgliedsbeiträge,
 *   - es ist zu Beginn des Zustands schon erteilt.
 * Mitgliedschaft, Partner und Mandat ändern ihren Anker nie; darum reicht die Prüfung am Zustand.
 *
 * Rechte und Protokoll gelten schon für die ganze Tabelle (2026_11_19_100000).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE beitragsvereinbarung_zustand
                ADD COLUMN sepa_mandat_id bigint REFERENCES sepa_mandat (id),
                ADD CONSTRAINT beitragsvereinbarung_mandat_nur_bei_lastschrift CHECK (sepa_mandat_id IS NULL OR zahlweise = 'lastschrift')
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION beitragsvereinbarung_mandat_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                m        sepa_mandat;
                v_zahler bigint;
            BEGIN
                IF NEW.sepa_mandat_id IS NULL THEN
                    RETURN NEW;
                END IF;
                SELECT * INTO m FROM sepa_mandat WHERE id = NEW.sepa_mandat_id;
                SELECT coalesce(NEW.zahler_partner_id, ms.partner_id) INTO v_zahler
                    FROM beitragsvereinbarung v JOIN mitgliedschaft ms ON ms.id = v.mitgliedschaft_id
                    WHERE v.id = NEW.beitragsvereinbarung_id;
                IF m.partner_id <> v_zahler THEN
                    RAISE EXCEPTION 'Das Mandat % gehört nicht dem Zahler dieser Beitragsvereinbarung. Zahlt jemand anderes, braucht es dessen Mandat (Fachkonzept 8.2).', m.mandatsreferenz
                        USING ERRCODE = 'check_violation';
                END IF;
                IF m.zweck <> 'beitrag' THEN
                    RAISE EXCEPTION 'Das Mandat % ist nicht für Mitgliedsbeiträge erteilt.', m.mandatsreferenz
                        USING ERRCODE = 'check_violation';
                END IF;
                IF m.erteilt_am > lower(NEW.gueltig) THEN
                    RAISE EXCEPTION 'Das Mandat % ist erst am % erteilt; die Vereinbarung kann es ab diesem Tag nutzen.', m.mandatsreferenz, to_char(m.erteilt_am, 'DD.MM.YYYY')
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER beitragsvereinbarung_mandat_pruefen
                BEFORE INSERT OR UPDATE OF sepa_mandat_id, zahler_partner_id, gueltig ON beitragsvereinbarung_zustand
                FOR EACH ROW EXECUTE FUNCTION beitragsvereinbarung_mandat_pruefen();
        SQL);
    }
};

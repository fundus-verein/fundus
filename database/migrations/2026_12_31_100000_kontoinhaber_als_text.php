<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Abweichender Kontoinhaber als Textfeld statt als eigener Partner (18.11.2026; Fachkonzept 5.4.4, 8.2).
 *
 * Bisher gab es für „Eltern zahlen“ einen Partner „nur Zahler“: Er bekam die Bankverbindung und das
 * Mandat, und die Beitragsvereinbarung verwies mit zahler_partner_id auf ihn. Das fällt weg:
 *
 *   - Bankverbindung und Mandat gehören immer dem Mitglied (Zahlungspflichtiger gegenüber dem Verein).
 *   - bankverbindung_zustand.kontoinhaber ist „falls abweichend“: leer = das Mitglied selbst. Ein
 *     Text genügt für die Lastschrift (Debitorname in pain.008) und für die Empfängerüberprüfung.
 *   - beitragsvereinbarung_zustand.zahler_partner_id entfällt; der Schuldner der Forderung ist immer das Mitglied.
 *
 * Die Informationspflichten (Vorabankündigung, Art. 14) laufen über das Mitglied. Es gibt noch keine
 * echte Installation, darum genügt diese einfache Migration ohne Datenübernahme: Wo noch ein
 * abweichender Zahler steht, geht der Verweis verloren (nur Demo- und Testdaten).
 *
 * Rechte (E-23) ändern sich nicht: Es kommen keine Tabellen dazu.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Kontoinhaber „falls abweichend“: leer oder höchstens 70 Zeichen (SEPA-Format)
        DB::statement('ALTER TABLE bankverbindung_zustand ALTER COLUMN kontoinhaber DROP NOT NULL');
        DB::statement('ALTER TABLE bankverbindung_zustand DROP CONSTRAINT bankverbindung_zustand_kontoinhaber_check');
        DB::statement(<<<'SQL'
            ALTER TABLE bankverbindung_zustand
                ADD CONSTRAINT bankverbindung_zustand_kontoinhaber_check
                CHECK (kontoinhaber IS NULL OR (btrim(kontoinhaber) <> '' AND length(kontoinhaber) <= 70))
        SQL);
        DB::statement("COMMENT ON COLUMN bankverbindung_zustand.kontoinhaber IS 'Kontoinhaber, falls abweichend vom Mitglied (so, wie die Bank ihn führt); leer = Mitglied selbst'");

        // Der Trigger nennt zahler_partner_id in seiner Spaltenliste; ohne ihn lässt sich die Spalte nicht löschen
        DB::statement('DROP TRIGGER beitragsvereinbarung_mandat_pruefen ON beitragsvereinbarung_zustand');
        DB::statement('ALTER TABLE beitragsvereinbarung_zustand DROP CONSTRAINT beitragsvereinbarung_zahlend_oder_befreit');
        DB::statement('ALTER TABLE beitragsvereinbarung_zustand DROP COLUMN zahler_partner_id');
        DB::statement(<<<'SQL'
            ALTER TABLE beitragsvereinbarung_zustand
                ADD CONSTRAINT beitragsvereinbarung_zahlend_oder_befreit CHECK (
                    (befreiungsgrund IS NULL AND rhythmus IS NOT NULL AND zahlweise IS NOT NULL)
                    OR (befreiungsgrund IS NOT NULL AND jahresbetrag IS NULL AND rhythmus IS NULL
                        AND zahlweise IS NULL))
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION beitragsvereinbarung_mandat_pruefen() RETURNS trigger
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
                SELECT ms.partner_id INTO v_zahler
                    FROM beitragsvereinbarung v JOIN mitgliedschaft ms ON ms.id = v.mitgliedschaft_id
                    WHERE v.id = NEW.beitragsvereinbarung_id;
                IF m.partner_id <> v_zahler THEN
                    RAISE EXCEPTION 'Das Mandat % gehört nicht dem Mitglied dieser Beitragsvereinbarung. Zahlt jemand anderes, steht er als Kontoinhaber an der Bankverbindung des Mitglieds (Fachkonzept 8.2).', m.mandatsreferenz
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
                BEFORE INSERT OR UPDATE OF sepa_mandat_id, gueltig ON beitragsvereinbarung_zustand
                FOR EACH ROW EXECUTE FUNCTION beitragsvereinbarung_mandat_pruefen();
        SQL);
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Administration und Facharbeit auf getrennten Konten, auch bei derselben Person (E-40, 19.11.2026).
 *
 * Kleine Vereine haben oft eine Person, die Kasse führt und Fundus betreut („Ein-Personen-Betrieb“). Das darf sein,
 * aber mit zwei Logins: ein Administrationskonto ohne Fachrechte und ein Fachkonto ohne Administratorrolle. So bleibt
 * die Leitplanke „Administrator ohne Fachdaten“ (4.1) auch für diese Person wahr, und die Abnahme der Einrichtung
 * (E-38) kann das Fachkonto übernehmen, weil sie nur ein anderes Konto verlangt.
 *
 *  1. konto_partner.zweitkonto: Ein Partner darf neben seinem Konto ein zweites haben, das nur der Administration
 *     dient. Je Partner und Tag höchstens ein gewöhnliches und höchstens ein Zweitkonto.
 *  2. Rollenzuweisung: Ein Konto hat an keinem Tag zugleich eine Rolle ohne Fachdaten (Administrator, Betreiber)
 *     und eine mit Fachdaten. Ein Zweitkonto bekommt nur Rollen ohne Fachdaten. Geprüft wird beim Aktivwerden
 *     einer Zuweisung; bestehende Kombinationen bleiben, bis sie enden (die Abnahme-Übersicht weist darauf hin).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE konto_partner ADD COLUMN zweitkonto boolean NOT NULL DEFAULT false');
        DB::statement('ALTER TABLE konto_partner DROP CONSTRAINT konto_partner_ein_konto_je_partner');
        DB::statement(<<<'SQL'
            ALTER TABLE konto_partner ADD CONSTRAINT konto_partner_ein_konto_je_partner
                EXCLUDE USING gist (partner_id WITH =, zweitkonto WITH =, gueltig WITH &&)
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION rollenzuweisung_konten_trennen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                fach boolean;
            BEGIN
                -- Nur wenn eine Zuweisung aktiv wird; früher beenden geht immer
                IF NEW.status <> 'aktiv' OR (TG_OP = 'UPDATE' AND OLD.status = 'aktiv') THEN
                    RETURN NEW;
                END IF;
                SELECT fachdaten INTO fach FROM rolle WHERE schluessel = NEW.rolle;

                IF fach AND EXISTS (
                    SELECT 1 FROM konto_partner k
                     WHERE k.user_id = NEW.user_id AND k.zweitkonto AND k.gueltig && NEW.gueltig) THEN
                    RAISE EXCEPTION 'Dieses Konto ist ein Zweitkonto nur für die Administration und bekommt keine Fachrolle (E-40).'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF EXISTS (
                    SELECT 1 FROM rollenzuweisung z JOIN rolle r ON r.schluessel = z.rolle
                     WHERE z.user_id = NEW.user_id AND z.id <> NEW.id AND z.status = 'aktiv'
                       AND z.gueltig && NEW.gueltig AND r.fachdaten <> fach) THEN
                    RAISE EXCEPTION 'Administration und Fachrollen gehören auf getrennte Konten. Wer beides macht, bekommt ein zweites Login (E-40).'
                        USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER konten_trennen BEFORE INSERT OR UPDATE ON rollenzuweisung FOR EACH ROW EXECUTE FUNCTION rollenzuweisung_konten_trennen()');
    }
};

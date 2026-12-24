<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Erkannte Rechnungen per GiroCode bezahlen (Fachkonzept 10.6.2, 2.12.2026).
 *
 * - **zahlungsreferenz:** Kundennummer oder angegebener Verwendungszweck. Die Erkennung liest sie schon (KI, GiroCode
 *   auf der Rechnung), bisher ging sie beim Ablegen verloren. Sie wird Verwendungszweck des GiroCodes und hilft wie
 *   bisher beim Abgleich mit dem Kontoumsatz. Sie gehört zum Beleginhalt: Nach dem Festschreiben ändert sie sich nicht
 *   mehr (I19, beleg_zahlung_schuetzen).
 * - **bezahlt_am, bezahlt_von:** Die Kasse hat die Überweisung angewiesen. Das ist eine Merkhilfe gegen doppeltes
 *   Bezahlen, bis der Kontoumsatz da ist; nachgewiesen ist die Zahlung erst durch die Buchung (I18). Darum lässt sich
 *   die Kennzeichnung mit Begründung zurücknehmen (z. B. Überweisung im Banking abgebrochen); wer wann was tat, steht
 *   im Änderungsprotokoll. Ein stornierter oder ersetzter Beleg ändert sich ohnehin nicht mehr (beleg_schuetzen).
 *   Keine Abschluss-Spalten (Abschluss::spalten): Der Beleg bleibt bis zum Festschreiben berichtigbar.
 * - Ohne Index auf bezahlt_von: Verweise auf users bekommen keinen (E-47).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE beleg
                ADD COLUMN zahlungsreferenz text CHECK (btrim(zahlungsreferenz) <> ''),
                ADD COLUMN bezahlt_am       timestamptz,
                ADD COLUMN bezahlt_von      bigint REFERENCES users (id),
                ADD CONSTRAINT beleg_bezahlt_vollstaendig CHECK ((bezahlt_am IS NULL) = (bezahlt_von IS NULL));

            COMMENT ON COLUMN beleg.zahlungsreferenz IS 'Kundennummer oder Verwendungszweck laut Rechnung; Verwendungszweck des GiroCodes';
            COMMENT ON COLUMN beleg.bezahlt_am IS 'Überweisung angewiesen (Merkhilfe bis zum Kontoumsatz); zurücknehmbar mit Begründung';

            CREATE OR REPLACE FUNCTION beleg_zahlung_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF (NEW.rechnungsnummer, NEW.zahlungsreferenz, NEW.iban_verschluesselt, NEW.iban_suchwert)
                   IS DISTINCT FROM (OLD.rechnungsnummer, OLD.zahlungsreferenz, OLD.iban_verschluesselt, OLD.iban_suchwert)
                   AND EXISTS (SELECT 1 FROM belegverknuepfung v JOIN buchung b ON b.id = v.buchung_id
                                WHERE v.beleg_id = OLD.id AND b.status = 'festgeschrieben') THEN
                    RAISE EXCEPTION 'Beleg % gehört zu einer festgeschriebenen Buchung; nur der Ablageort darf sich ändern (I19).', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            DROP TRIGGER beleg_zahlung_schuetzen ON beleg;
            CREATE TRIGGER beleg_zahlung_schuetzen
                BEFORE UPDATE OF rechnungsnummer, zahlungsreferenz, iban_verschluesselt, iban_suchwert ON beleg
                FOR EACH ROW EXECUTE FUNCTION beleg_zahlung_schuetzen();
        SQL);
        DB::statement('GRANT UPDATE (zahlungsreferenz, bezahlt_am, bezahlt_von) ON beleg TO '.Rechte::ANWENDUNG);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER beleg_zahlung_schuetzen ON beleg;
            CREATE OR REPLACE FUNCTION beleg_zahlung_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF (NEW.rechnungsnummer, NEW.iban_verschluesselt, NEW.iban_suchwert)
                   IS DISTINCT FROM (OLD.rechnungsnummer, OLD.iban_verschluesselt, OLD.iban_suchwert)
                   AND EXISTS (SELECT 1 FROM belegverknuepfung v JOIN buchung b ON b.id = v.buchung_id
                                WHERE v.beleg_id = OLD.id AND b.status = 'festgeschrieben') THEN
                    RAISE EXCEPTION 'Beleg % gehört zu einer festgeschriebenen Buchung; nur der Ablageort darf sich ändern (I19).', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER beleg_zahlung_schuetzen
                BEFORE UPDATE OF rechnungsnummer, iban_verschluesselt, iban_suchwert ON beleg
                FOR EACH ROW EXECUTE FUNCTION beleg_zahlung_schuetzen();
            ALTER TABLE beleg DROP COLUMN zahlungsreferenz, DROP COLUMN bezahlt_am, DROP COLUMN bezahlt_von;
        SQL);
    }
};

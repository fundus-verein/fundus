<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ein Geschäftsjahr geht erst nach seinem letzten Tag in die Prüfung und in den Abschluss (Fachkonzept 10.8; Audit
 * 22.12.2026, N8; Entscheidung 22.12.2026). Der Abschluss ist endgültig: Zu früh gesetzt, ließe sich im laufenden
 * Jahr nichts mehr buchen. Darum steht die Regel auch in der Datenbank. Der Trigger bleibt sonst wie in
 * 2027_05_03_100000_jahresabschluss_massenloeschung. Wieder öffnen geht jederzeit, auch für ein Jahr, das vor dieser
 * Regel zu früh in Prüfung kam.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION geschaeftsjahr_status_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF OLD.status = 'abgeschlossen' THEN
                    RAISE EXCEPTION 'Geschäftsjahr % ist abgeschlossen und ändert sich nicht mehr (10.8).', OLD.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                IF NEW.status = 'abgeschlossen' AND OLD.status <> 'in Prüfung' THEN
                    RAISE EXCEPTION 'Abschließen lässt sich nur ein Geschäftsjahr „in Prüfung“ (10.8).' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status <> OLD.status AND NEW.status <> 'offen' AND upper(NEW.zeitraum) > current_date THEN
                    RAISE EXCEPTION 'Geschäftsjahr % endet erst am % (10.8).', NEW.bezeichnung, to_char(upper(NEW.zeitraum) - 1, 'DD.MM.YYYY')
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status = 'abgeschlossen' AND EXISTS (
                    SELECT 1 FROM buchung b WHERE b.geschaeftsjahr_id = NEW.id AND b.status = 'erfasst') THEN
                    RAISE EXCEPTION 'Geschäftsjahr % hat noch nicht festgeschriebene Buchungen (10.8, I19).', NEW.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }
};

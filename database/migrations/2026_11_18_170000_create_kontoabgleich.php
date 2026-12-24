<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kontoabgleich und Kassenbericht (Fachkonzept 10.7, 5.4.11, I51): Je Geldkonto wird der Saldo
 * laut Bank bzw. laut Zählung mit dem Bestand in Fundus verglichen und das Ergebnis festgehalten.
 * Bei der Barkasse ist das der Kassenbericht mit Zählung, an jedem Tag mit Barbewegung.
 *
 *   saldo_system  Bestand in Fundus am Ende des Stichtags als Momentaufnahme. Die Datenbank
 *                 rechnet ihn selbst aus (geldkonto_bestand), damit er nie „passend gemacht“ wird.
 *   differenz     Ist minus Fundus. Eine Differenz wird nie still ausgeglichen; sie braucht eine
 *                 Erklärung, und die Korrektur ist eine eigene Buchung (10.7).
 *   zaehlung      bei einer Zählung die Stückelung in Cent => Anzahl; muss den Saldo ergeben.
 *
 * Ein Abgleich ist ein Ereignis und ändert sich nie; ein falscher wird durch einen neuen ersetzt.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Bestand eines Geldkontos am Ende eines Tages: Eröffnungssaldo des ersten Geschäftsjahres
        // plus alle Umsätze bis einschließlich Stichtag (wie App\Kassenbuch\Kontoumsaetze::bestand).
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION geldkonto_bestand(p_konto bigint, p_tag date) RETURNS numeric
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT coalesce((SELECT e.betrag FROM eroeffnungssaldo e JOIN geschaeftsjahr j ON j.id = e.geschaeftsjahr_id
                                  WHERE e.geldkonto_id = p_konto ORDER BY lower(j.zeitraum) LIMIT 1), 0)
                     + coalesce((SELECT sum(betrag) FROM kontoumsatz WHERE geldkonto_id = p_konto AND buchungstag <= p_tag), 0)
            $$;
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE kontoabgleich (
                id                bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                geldkonto_id      bigint        NOT NULL REFERENCES geldkonto (id),
                stichtag          date          NOT NULL,
                saldo_ist         numeric(14,2) NOT NULL,   -- laut Bank bzw. Zählung
                saldo_system      numeric(14,2) NOT NULL,   -- laut Fundus, setzt der Trigger
                differenz         numeric(14,2) GENERATED ALWAYS AS (saldo_ist - saldo_system) STORED,
                zaehlung          jsonb,
                beleg_id          bigint        REFERENCES beleg (id),
                kommentar         text,
                durchgefuehrt_von bigint        NOT NULL REFERENCES users (id),
                angelegt_am       timestamptz   NOT NULL DEFAULT now(),
                CONSTRAINT kontoabgleich_differenz_erklaert CHECK (saldo_ist = saldo_system OR btrim(coalesce(kommentar, '')) <> ''),
                CONSTRAINT kontoabgleich_zaehlung_objekt CHECK (zaehlung IS NULL OR jsonb_typeof(zaehlung) = 'object')
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION kontoabgleich_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                summe   bigint := 0;
                stueck  record;
            BEGIN
                IF NEW.stichtag > current_date THEN
                    RAISE EXCEPTION 'Ein Abgleich liegt nicht in der Zukunft.' USING ERRCODE = 'check_violation';
                END IF;
                -- Kassenbericht: Bei der Barkasse wird gezählt, nicht abgelesen (10.7, I51)
                IF NEW.zaehlung IS NULL AND (SELECT kontoart FROM geldkonto WHERE id = NEW.geldkonto_id) = 'Barkasse' THEN
                    RAISE EXCEPTION 'Bei der Barkasse gehört zum Abgleich eine Zählung (Kassenbericht).' USING ERRCODE = 'check_violation';
                END IF;
                -- Der Bestand laut Fundus kommt immer aus der Datenbank, nie aus der Anwendung
                NEW.saldo_system := geldkonto_bestand(NEW.geldkonto_id, NEW.stichtag);

                IF NEW.zaehlung IS NOT NULL THEN
                    FOR stueck IN SELECT key, value FROM jsonb_each(NEW.zaehlung) LOOP
                        IF stueck.key NOT IN ('50000','20000','10000','5000','2000','1000','500','200','100','50','20','10','5','2','1')
                           OR jsonb_typeof(stueck.value) <> 'number' OR (stueck.value)::numeric < 0
                           OR (stueck.value)::numeric <> trunc((stueck.value)::numeric) THEN
                            RAISE EXCEPTION 'Zählung: ungültige Angabe % = %.', stueck.key, stueck.value USING ERRCODE = 'check_violation';
                        END IF;
                        summe := summe + stueck.key::bigint * (stueck.value)::bigint;
                    END LOOP;
                    IF summe <> round(NEW.saldo_ist * 100) THEN
                        RAISE EXCEPTION 'Die Zählung ergibt % €, angegeben sind % €.', summe / 100.0, NEW.saldo_ist USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER kontoabgleich_pruefen
                BEFORE INSERT ON kontoabgleich
                FOR EACH ROW EXECUTE FUNCTION kontoabgleich_pruefen();
        SQL);

        DB::statement('CREATE INDEX kontoabgleich_konto_tag ON kontoabgleich (geldkonto_id, stichtag)');
        Protokoll::fuehren('kontoabgleich');
        Rechte::anfuegen('kontoabgleich');
        DB::statement('GRANT EXECUTE ON FUNCTION geldkonto_bestand(bigint, date) TO '.Rechte::ANWENDUNG);
    }
};

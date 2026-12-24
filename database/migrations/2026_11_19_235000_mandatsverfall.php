<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Verfall eines SEPA-Mandats (Fachkonzept 8.2, 5.4.4): Ein Mandat, mit dem 36 Monate lang keine
 * Lastschrift eingereicht wurde, gilt nicht mehr (SEPA-Regelwerk; Regelwerkswert, für den Verein
 * nicht änderbar, deshalb hier fest).
 *
 *   sepa_mandat_letzte_nutzung(mandat)  Einzugstermin der letzten eingereichten Lastschrift (Lauf
 *                                       eingereicht, gutgeschrieben oder abgeschlossen, Position nicht
 *                                       ausgeschlossen), sonst die letzte Nutzung laut Übernahme; null,
 *                                       wenn nie genutzt
 *   sepa_mandat_verfaellt_am(mandat)    letzte Nutzung (sonst Erteilung) plus 36 Monate
 *
 * Hart in der Datenbank: Eine Lastschriftposition mit einem Mandat, das am Einzugstermin verfallen
 * ist, wird nicht angenommen, auch wenn sein Status noch „aktiv“ lautet.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Letzte Nutzung je Mandat (auch Vorabankündigung und Mandatsprüfung lesen je Mandat)
        DB::statement('CREATE INDEX lastschriftposition_mandat_index ON lastschriftposition (sepa_mandat_id)');

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION sepa_mandat_letzte_nutzung(p_mandat bigint) RETURNS date
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT nullif(greatest(
                    coalesce((SELECT max(l.faelligkeit) FROM lastschriftposition p JOIN lastschriftlauf l ON l.id = p.lastschriftlauf_id
                               WHERE p.sepa_mandat_id = p_mandat
                                 AND lastschriftlauf_status(l.id) IN ('eingereicht', 'gutgeschrieben', 'abgeschlossen')
                                 AND NOT EXISTS (SELECT FROM lastschriftposition_ausschluss a WHERE a.lastschriftposition_id = p.id)), '-infinity'),
                    coalesce((SELECT m.uebernahme_letzte_nutzung FROM sepa_mandat m WHERE m.id = p_mandat), '-infinity')
                ), '-infinity'::date)
            $$;

            CREATE FUNCTION sepa_mandat_verfaellt_am(p_mandat bigint) RETURNS date
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT (coalesce(sepa_mandat_letzte_nutzung(m.id), m.erteilt_am) + interval '36 months')::date
                  FROM sepa_mandat m WHERE m.id = p_mandat
            $$;

            CREATE FUNCTION lastschriftposition_mandat_nicht_verfallen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_termin date;
                v_verfall date := sepa_mandat_verfaellt_am(NEW.sepa_mandat_id);
            BEGIN
                SELECT faelligkeit INTO v_termin FROM lastschriftlauf WHERE id = NEW.lastschriftlauf_id;
                IF v_termin >= v_verfall THEN
                    RAISE EXCEPTION 'Mandat %: am % verfallen (36 Monate ohne Lastschrift, 8.2).', NEW.mandatsreferenz, to_char(v_verfall, 'DD.MM.YYYY')
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER lastschriftposition_mandat_nicht_verfallen BEFORE INSERT ON lastschriftposition
                FOR EACH ROW EXECUTE FUNCTION lastschriftposition_mandat_nicht_verfallen();
        SQL);
    }
};

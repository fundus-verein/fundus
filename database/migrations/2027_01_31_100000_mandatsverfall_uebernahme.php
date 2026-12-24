<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Verfall übernommener Mandate ohne bekannte letzte Nutzung (Fachkonzept 6.5, 8.2; 21.11.2026).
 *
 * Der Altdatenimport legt Mandate mit „noch nie genutzt“ an, wenn die Bank die Referenz noch nicht kennt
 * (Lastschrift ohne Mandatsreferenz im Altsystem, doppelte Referenz) oder das Mandat nach dem letzten Lauf
 * unterschrieben wurde. Damit wird die erste Lastschrift eine Erstlastschrift (FRST). Der Verfall rechnete dann
 * ab der Unterschrift; ein 2020 unterschriebenes, im Altsystem bis zuletzt eingezogenes Mandat galt seit 2023 als
 * verfallen, und der nächste Lastschriftlauf hätte es auf „verfallen“ gesetzt.
 *
 * Jetzt beginnen die 36 Monate bei solchen Mandaten frühestens mit der Übernahme (Anlage in Fundus): Die
 * Übernahme hat nur Mandate aktiver Lastschriftzahler, das Datum ihres letzten Einzugs ist nicht bekannt. Das
 * Mandat selbst bleibt unverändert (es ändert sich nie, Schutz-Trigger), es ändert sich nur die Rechnung.
 * Mandate aus der Verwaltung (uebernahme_genutzt leer) und übernommene mit bekannter Nutzung rechnen wie bisher.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION sepa_mandat_verfaellt_am(p_mandat bigint) RETURNS date
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT (coalesce(
                           sepa_mandat_letzte_nutzung(m.id),
                           CASE WHEN m.uebernahme_genutzt = false
                                THEN greatest(m.erteilt_am, (m.angelegt_am AT TIME ZONE 'Europe/Berlin')::date)
                                ELSE m.erteilt_am END
                       ) + interval '36 months')::date
                  FROM sepa_mandat m WHERE m.id = p_mandat
            $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION sepa_mandat_verfaellt_am(p_mandat bigint) RETURNS date
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT (coalesce(sepa_mandat_letzte_nutzung(m.id), m.erteilt_am) + interval '36 months')::date
                  FROM sepa_mandat m WHERE m.id = p_mandat
            $$;
        SQL);
    }
};

<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * E-Mail-Adressen zum Stichtag (Analyse 2.12.2026).
 *
 * „An welche Adresse geht die Mail?“ stand an rund 12 Stellen mit 3 Regeln. Nur die Kanalwahl nahm die zustellbare,
 * bestätigte, neueste Adresse; Antragsteller- und Rückfrage-Links, Portal-Änderungsmeldung und Weiterleitung nahmen die
 * älteste, auch wenn sie unzustellbar war. Jetzt gilt überall die Regel der Kanalwahl (Fachkonzept 11.1):
 *
 *   partner_email(partner, tag)       alle Adressen am Tag, rang 1 = Versandadresse: zustellbare vor unzustellbaren,
 *                                     bestätigte vor unbestätigten, dann die neueste. Spalte `zustellbar` für Filter.
 *   partner_zur_email(adresse, tag)   die Partner, denen die Adresse am Tag gehört (Groß-/Kleinschreibung egal)
 *
 * Tabellenfunktionen, keine skalaren Funktionen (E-53): PostgreSQL bettet sie ein.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION partner_email(p_partner_id bigint, p_stichtag date)
            RETURNS TABLE (rang bigint, email_adresse_id bigint, email_adresse_zustand_id bigint, adresse text,
                           bestaetigt_am date, unzustellbar_seit date, zustellbar boolean)
            LANGUAGE sql STABLE PARALLEL SAFE ROWS 1
            AS $$
                SELECT row_number() OVER (ORDER BY (z.unzustellbar_seit IS NULL OR z.unzustellbar_seit > p_stichtag) DESC,
                                                   z.bestaetigt_am IS NOT NULL DESC, e.id DESC),
                       e.id, z.id, z.adresse, z.bestaetigt_am, z.unzustellbar_seit,
                       z.unzustellbar_seit IS NULL OR z.unzustellbar_seit > p_stichtag
                  FROM fundus.email_adresse e
                  JOIN fundus.email_adresse_zustand z ON z.email_adresse_id = e.id AND z.gueltig @> p_stichtag
                 WHERE e.partner_id = p_partner_id
            $$;

            CREATE FUNCTION partner_zur_email(p_adresse text, p_stichtag date)
            RETURNS TABLE (partner_id bigint, email_adresse_id bigint)
            LANGUAGE sql STABLE PARALLEL SAFE ROWS 1
            AS $$
                SELECT e.partner_id, e.id
                  FROM fundus.email_adresse e
                  JOIN fundus.email_adresse_zustand z ON z.email_adresse_id = e.id AND z.gueltig @> p_stichtag
                 WHERE lower(z.adresse) = lower(btrim(p_adresse))
            $$;

            COMMENT ON FUNCTION partner_email(bigint, date) IS 'Partner: E-Mail-Adressen am Stichtag, rang 1 = Versandadresse (zustellbar, bestätigt, neueste)';
            COMMENT ON FUNCTION partner_zur_email(text, date) IS 'Partner: wem eine E-Mail-Adresse am Stichtag gehört';
        SQL);

        foreach (['partner_email(bigint, date)', 'partner_zur_email(text, date)'] as $funktion) {
            DB::statement("GRANT EXECUTE ON FUNCTION {$funktion} TO ".Rechte::ANWENDUNG);
        }
    }
};

<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Löschfrist des Zugriffsprotokolls (Fachkonzept 17.4: Lesezugriffe 1 Jahr, Exportvorgänge 3 Jahre; 18.1).
 *
 * Das Zugriffsprotokoll hält fest, wer wessen Bankdaten angesehen oder welche Liste an wen exportiert hat. Es ist
 * selbst personenbezogen und darf nicht unbegrenzt wachsen (Art. 5 Abs. 1 lit. e DSGVO). Die Anwendung darf nur
 * anfügen, damit niemand eigene Spuren verwischt; darum löscht nur diese Funktion, und nur Einträge nach der Frist.
 * Wie beim Anmeldeprotokoll stehen Untergrenzen hier fest (Ansichten 30 Tage, Exporte 1 Jahr): Auch ein falsch
 * gesetzter Parameter oder ein Aufruf am Dienst vorbei löscht keine frischen Spuren.
 *
 * Der bisherige Trigger `unveraenderlich` verbot jedes DELETE, auch dem Eigentümer. Er wird durch einen Trigger ersetzt,
 * der UPDATE weiter immer verbietet und DELETE nur zulässt, wenn diese Funktion läuft (Schalter nur für die eigene
 * Transaktion) und die Zeile älter als die feste Untergrenze ist. Die Anwendung hat ohnehin kein DELETE-Recht.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_zugriffsprotokoll_loeschen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'DELETE'
                   AND current_setting('fundus.zugriffsprotokoll_aufraeumen', true) = 'an'
                   AND OLD.zeitpunkt < now() - (CASE OLD.art WHEN 'export' THEN interval '365 days' ELSE interval '30 days' END) THEN
                    RETURN OLD;
                END IF;
                RAISE EXCEPTION '% auf % ist nicht erlaubt (unveränderlich, gelöscht wird nur nach der Frist)', TG_OP, TG_TABLE_NAME;
            END
            $$
        SQL);
        DB::statement('DROP TRIGGER unveraenderlich ON zugriffsprotokoll');
        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON zugriffsprotokoll FOR EACH ROW EXECUTE FUNCTION pruefe_zugriffsprotokoll_loeschen()');

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION zugriffsprotokoll_aufraeumen(p_tage_ansicht integer, p_tage_export integer) RETURNS integer
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = fundus, public
            AS $$
            DECLARE
                anzahl integer;
            BEGIN
                IF p_tage_ansicht IS NULL OR p_tage_ansicht < 30 THEN
                    RAISE EXCEPTION 'Ansichten bleiben mindestens 30 Tage im Zugriffsprotokoll (angefragt: %).', p_tage_ansicht
                        USING ERRCODE = 'check_violation';
                END IF;
                IF p_tage_export IS NULL OR p_tage_export < 365 THEN
                    RAISE EXCEPTION 'Exporte bleiben mindestens 365 Tage im Zugriffsprotokoll (angefragt: %).', p_tage_export
                        USING ERRCODE = 'check_violation';
                END IF;
                PERFORM set_config('fundus.zugriffsprotokoll_aufraeumen', 'an', true);
                DELETE FROM zugriffsprotokoll
                 WHERE zeitpunkt < now() - make_interval(days => CASE art WHEN 'export' THEN p_tage_export ELSE p_tage_ansicht END);
                GET DIAGNOSTICS anzahl = ROW_COUNT;
                PERFORM set_config('fundus.zugriffsprotokoll_aufraeumen', '', true);
                RETURN anzahl;
            END
            $$;
            REVOKE ALL ON FUNCTION zugriffsprotokoll_aufraeumen(integer, integer) FROM PUBLIC;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION zugriffsprotokoll_aufraeumen(integer, integer) TO '.Rechte::ANWENDUNG);
    }
};

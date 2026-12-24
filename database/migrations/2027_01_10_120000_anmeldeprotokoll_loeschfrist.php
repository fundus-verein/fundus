<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Löschfrist des Anmeldeprotokolls (Fachkonzept 17.4, 17.5; Sicherheitsprüfung 19.11.2026, M10).
 *
 * Die Anwendung darf am Anmeldeprotokoll nur anfügen, damit niemand eigene Spuren verwischt. Alte Einträge
 * (IP-Adressen, bei Fehlversuchen die eingegebene E-Mail-Adresse) sollen aber nicht unbegrenzt bleiben
 * (Art. 5 Abs. 1 lit. e DSGVO). Darum löscht nur diese Funktion, und nur Einträge, die älter als die Frist
 * sind. Die Untergrenze von sieben Tagen steht hier fest: Auch ein falsch gesetzter Parameter oder ein
 * Aufruf am Dienst vorbei löscht keine frischen Spuren.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION anmeldeprotokoll_aufraeumen(p_tage integer) RETURNS integer
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = fundus, public
            AS $$
            DECLARE
                anzahl integer;
            BEGIN
                IF p_tage IS NULL OR p_tage < 7 THEN
                    RAISE EXCEPTION 'Das Anmeldeprotokoll bleibt mindestens 7 Tage (angefragt: %).', p_tage
                        USING ERRCODE = 'check_violation';
                END IF;
                DELETE FROM anmeldeprotokoll WHERE zeitpunkt < now() - make_interval(days => p_tage);
                GET DIAGNOSTICS anzahl = ROW_COUNT;
                RETURN anzahl;
            END
            $$;
            REVOKE ALL ON FUNCTION anmeldeprotokoll_aufraeumen(integer) FROM PUBLIC;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION anmeldeprotokoll_aufraeumen(integer) TO '.Rechte::ANWENDUNG);
    }
};

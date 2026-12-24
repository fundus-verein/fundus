<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zustellereignisse für E-Mail-Nachrichten (Fachkonzept 11.3: Versand in Wellen, Zustellstatus).
 *
 *   nachricht_zustellung  Ereignis: versendet (vom Mail-Server angenommen, mit Message-ID),
 *                         fehlgeschlagen (Versuch mit Fehlermeldung; ein späterer Versuch folgt)
 *                         oder unzustellbar (Rückläufer, kommt mit der Postfach-Anbindung 11.6)
 *
 * Hart in der Datenbank: je Nachricht höchstens ein „versendet“ (eindeutiger Teilindex), damit eine
 * Nachricht auch bei zwei gleichzeitigen Versandläufen nur einmal hinausgeht; Ereignisse nur an
 * E-Mail-Nachrichten (Briefe bekommen mit dem Briefstapel eigene). Nur anfügen.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE nachricht_zustellung (
                id           bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nachricht_id bigint      NOT NULL REFERENCES nachricht (id),
                ereignis     text        NOT NULL CHECK (ereignis IN ('versendet', 'fehlgeschlagen', 'unzustellbar')),
                zeitpunkt    timestamptz NOT NULL DEFAULT now(),
                message_id   text,
                detail       text,
                CONSTRAINT nachricht_zustellung_fehler_mit_detail CHECK (ereignis = 'versendet' OR btrim(coalesce(detail, '')) <> '')
            )
        SQL);
        DB::statement("CREATE UNIQUE INDEX nachricht_zustellung_einmal_versendet ON nachricht_zustellung (nachricht_id) WHERE ereignis = 'versendet'");
        // Der Versandlauf sucht Nachrichten ohne „versendet“ und zählt Fehlversuche je Nachricht
        DB::statement('CREATE INDEX nachricht_zustellung_nachricht_index ON nachricht_zustellung (nachricht_id)');

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_nachricht_zustellung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM nachricht WHERE id = NEW.nachricht_id AND kanal = 'email') THEN
                    RAISE EXCEPTION 'Zustellereignisse gibt es nur für E-Mail-Nachrichten.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER nachricht_zustellung_pruefen BEFORE INSERT ON nachricht_zustellung
                FOR EACH ROW EXECUTE FUNCTION pruefe_nachricht_zustellung();
        SQL);

        Protokoll::fuehren('nachricht_zustellung');
        Rechte::anfuegen('nachricht_zustellung');
    }
};

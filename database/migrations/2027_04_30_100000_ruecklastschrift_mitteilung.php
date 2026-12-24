<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mitteilung zur Rücklastschrift (Fachkonzept 8.4, 11.3; 4.12.2026).
 *
 *   kommunikationszweck „ruecklastschrift“   Pflichtkommunikation aus der Mitgliedschaft wie die Mahnung, darum ohne
 *                                            Einwilligung, E-Mail oder Brief. Gruppe „beitrag“ vor der Mahnung.
 *   ruecklastschrift_mitteilung              welche Nachricht welche Rücklastschrift mitteilt. Ein Schreiben kann
 *                                            mehrere Rücklastschriften eines Zahlers nennen; wird es im Ausgang
 *                                            verworfen, darf derselbe Fall erneut angeschrieben werden. Darum eine
 *                                            angefügte Zuordnung und keine einmal setzbare Spalte an ruecklastschrift.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(
            'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal, gruppe, reihenfolge)
             values (?, ?, ?, ?, ?, ?::text[], ?, ?, ?)',
            ['ruecklastschrift', 'Mitteilung zur Rücklastschrift', true, 'nie', null, '{email,brief}', 'email', 'beitrag', 68],
        );

        DB::unprepared(<<<'SQL'
            CREATE TABLE ruecklastschrift_mitteilung (
                ruecklastschrift_id bigint NOT NULL REFERENCES ruecklastschrift (id),
                nachricht_id        bigint NOT NULL REFERENCES nachricht (id),
                PRIMARY KEY (ruecklastschrift_id, nachricht_id)
            );
            COMMENT ON TABLE ruecklastschrift_mitteilung IS 'Lastschrift: welche Nachricht eine Rücklastschrift dem Zahler mitteilt';
            CREATE INDEX ruecklastschrift_mitteilung_nachricht_index ON ruecklastschrift_mitteilung (nachricht_id);

            -- Nur Nachrichten zum Zweck „Mitteilung zur Rücklastschrift“
            CREATE FUNCTION pruefe_ruecklastschrift_mitteilung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM nachricht n WHERE n.id = NEW.nachricht_id AND n.zweck = 'ruecklastschrift') THEN
                    RAISE EXCEPTION 'Eine Rücklastschrift wird nur mit einer Mitteilung zur Rücklastschrift verknüpft.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER ruecklastschrift_mitteilung_pruefen BEFORE INSERT ON ruecklastschrift_mitteilung
                FOR EACH ROW EXECUTE FUNCTION pruefe_ruecklastschrift_mitteilung();
            CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON ruecklastschrift_mitteilung
                FOR EACH ROW EXECUTE FUNCTION unveraenderlich();
        SQL);

        Protokoll::fuehren('ruecklastschrift_mitteilung');
        Rechte::anfuegen('ruecklastschrift_mitteilung');
    }
};

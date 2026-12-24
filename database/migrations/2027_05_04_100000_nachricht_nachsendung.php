<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eine gesendete E-Mail noch einmal als Brief nachsenden (Fachkonzept 11.3; 10.12.2026).
 *
 *   nachricht.nachgesandt_von   die E-Mail, die dieser Brief nachsendet. Die E-Mail bleibt unverändert als Nachweis
 *                               stehen; der Brief ist eine eigene Nachricht mit eigenem Weg durch Ausgang und
 *                               Briefstapel. Leer bei allen anderen Nachrichten.
 *
 * Hart in der Datenbank: Nur ein Brief sendet nach, und nur eine E-Mail an dieselbe Person (CHECK und Trigger). Die Spalte
 * wird beim Anlegen gesetzt und ändert sich nie (pruefe_nachricht_bearbeiten lässt nur Inhalt, Kanal und Ziel ändern).
 * Ein nachsendender Brief wechselt darum auch nicht zur E-Mail (CHECK).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE nachricht
                ADD COLUMN nachgesandt_von bigint REFERENCES nachricht (id),
                ADD CONSTRAINT nachricht_nachsendung_als_brief CHECK (nachgesandt_von IS NULL OR kanal = 'brief');
            COMMENT ON COLUMN nachricht.nachgesandt_von IS 'die E-Mail, die dieser Brief nachsendet';
            CREATE INDEX nachricht_nachgesandt_von_index ON nachricht (nachgesandt_von);

            CREATE FUNCTION pruefe_nachricht_nachsendung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM nachricht m WHERE m.id = NEW.nachgesandt_von AND m.kanal = 'email'
                                  AND m.partner_id IS NOT NULL AND m.partner_id = NEW.partner_id) THEN
                    RAISE EXCEPTION 'Ein Brief sendet nur eine E-Mail an dieselbe Person nach.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER nachricht_nachsendung_pruefen BEFORE INSERT ON nachricht
                FOR EACH ROW WHEN (NEW.nachgesandt_von IS NOT NULL) EXECUTE FUNCTION pruefe_nachricht_nachsendung();
        SQL);
    }
};

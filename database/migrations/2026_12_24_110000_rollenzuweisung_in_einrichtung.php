<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rollen in der Einrichtung (E-38, Entscheidung 18.11.2026).
 *
 * Solange der Verein in Einrichtung ist, darf der Administrator auch sich selbst Rollen geben, ohne zweite Person.
 * Diese Zuweisungen tragen `in_einrichtung` und stehen hervorgehoben in der Abnahme-Übersicht. Die Datenbank erlaubt
 * das Kennzeichen nur, solange die Einrichtung läuft; danach gilt I65 wieder ohne Ausnahme.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE rollenzuweisung ADD COLUMN in_einrichtung boolean NOT NULL DEFAULT false');
        DB::statement('ALTER TABLE rollenzuweisung DROP CONSTRAINT rollenzuweisung_aktiv_nur_mit_freigabe');
        DB::statement(<<<'SQL'
            ALTER TABLE rollenzuweisung ADD CONSTRAINT rollenzuweisung_aktiv_nur_mit_freigabe CHECK (
                status <> 'aktiv' OR ersteinrichtung OR entschieden_von IS NOT NULL
                OR (ohne_zweitfreigabe AND (beantragt_von <> user_id OR in_einrichtung)))
        SQL);
        DB::statement('ALTER TABLE rollenzuweisung ADD CONSTRAINT rollenzuweisung_in_einrichtung CHECK (NOT in_einrichtung OR ohne_zweitfreigabe)');

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION rollenzuweisung_einrichtung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.in_einrichtung AND betriebsphase() <> 'in_einrichtung' THEN
                    RAISE EXCEPTION 'Die Einrichtung ist abgeschlossen; eigene Rollen braucht eine zweite Person (I65).' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER einrichtung BEFORE INSERT ON rollenzuweisung FOR EACH ROW EXECUTE FUNCTION rollenzuweisung_einrichtung_pruefen()');
    }
};

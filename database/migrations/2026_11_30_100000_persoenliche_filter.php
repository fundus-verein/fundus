<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Persönliche gespeicherte Filter (Fachkonzept 6.4; 18.11.2026).
 *
 *   gespeicherter_filter.besitzer_id  leer = vereinsweit; sonst sieht und ändert nur diese Person den Filter.
 *
 * Eine regelbasierte Gruppe rechnet nur mit vereinsweiten Filtern (Trigger gruppe_regel_vereinsweit),
 * sonst hinge eine gemeinsame Gruppe am privaten Filter einer Person. Die Bezeichnung ist darum nicht
 * mehr vereinsweit eindeutig, sondern je Besitzer (vereinsweit = ein Besitzer); das prüft der Dienst.
 * Rechte und Protokoll der Tabelle gelten schon; die neue Spalte erbt sie.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE gespeicherter_filter ADD COLUMN besitzer_id bigint REFERENCES users (id)');
        DB::statement('ALTER TABLE gespeicherter_filter_zustand DROP CONSTRAINT gespeicherter_filter_bezeichnung_eindeutig');

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION gruppe_regel_vereinsweit() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.filter_id IS NOT NULL
                   AND (SELECT besitzer_id FROM gespeicherter_filter WHERE id = NEW.filter_id) IS NOT NULL THEN
                    RAISE EXCEPTION 'Eine Gruppe rechnet nur mit einem vereinsweiten Filter, nicht mit einem persönlichen.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER gruppe_regel_vereinsweit
                BEFORE INSERT OR UPDATE OF filter_id ON gruppe_zustand
                FOR EACH ROW EXECUTE FUNCTION gruppe_regel_vereinsweit();
        SQL);
    }
};

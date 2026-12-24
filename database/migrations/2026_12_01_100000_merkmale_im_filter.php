<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Freie Merkmale als Kriterium gespeicherter Filter (Fachkonzept 6.4, 5.4.1).
 *
 * Ein Merkmal kann ein eigenes Recht zum Sehen haben. Vereinsweite Filter (und damit regelbasierte
 * Gruppen, deren Mitglieder alle mit der Gruppenliste sehen) dürfen darum nur Merkmale nutzen, die
 * jeder mit der Mitgliederliste sieht (`recht_sehen = 'mitglieder_sehen'`), solange der Filter gilt.
 * Sonst verriete die Gruppe, wer ein geschütztes Merkmal hat. Persönliche Filter sind frei; dort
 * prüft die Oberfläche, dass die Person das Merkmal sieht.
 *
 * Zwei Trigger, weil sich beide Seiten ändern können: der Filter (neue Fassung) und das Merkmal
 * (anderes Recht ab einem Datum). Keine neue Tabelle, darum kein Protokoll und keine Rechte.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION filter_merkmal_fuer_alle() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.definition ? 'merkmal'
                   AND (SELECT besitzer_id FROM gespeicherter_filter WHERE id = NEW.gespeicherter_filter_id) IS NULL
                   AND EXISTS (SELECT 1 FROM merkmalsdefinition_zustand
                                WHERE merkmalsdefinition_id = (NEW.definition -> 'merkmal' ->> 'id')::bigint
                                  AND gueltig && NEW.gueltig AND recht_sehen <> 'mitglieder_sehen') THEN
                    RAISE EXCEPTION 'Ein vereinsweiter Filter nutzt nur Merkmale, die alle mit der Mitgliederliste sehen.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER filter_merkmal_fuer_alle
                BEFORE INSERT OR UPDATE OF definition, gueltig ON gespeicherter_filter_zustand
                FOR EACH ROW EXECUTE FUNCTION filter_merkmal_fuer_alle();

            CREATE FUNCTION merkmal_recht_in_filtern() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.recht_sehen <> 'mitglieder_sehen'
                   AND EXISTS (SELECT 1 FROM gespeicherter_filter_zustand z
                                 JOIN gespeicherter_filter f ON f.id = z.gespeicherter_filter_id
                                WHERE f.besitzer_id IS NULL
                                  AND (z.definition -> 'merkmal' ->> 'id')::bigint = NEW.merkmalsdefinition_id
                                  AND z.gueltig && NEW.gueltig) THEN
                    RAISE EXCEPTION 'Ein vereinsweiter Filter nutzt dieses Merkmal; es muss für alle mit der Mitgliederliste sichtbar bleiben.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER merkmal_recht_in_filtern
                BEFORE INSERT OR UPDATE OF recht_sehen, gueltig ON merkmalsdefinition_zustand
                FOR EACH ROW EXECUTE FUNCTION merkmal_recht_in_filtern();
        SQL);
    }
};

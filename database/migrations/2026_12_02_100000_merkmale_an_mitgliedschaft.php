<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Freie Merkmale an der Mitgliedschaft (Fachkonzept 5.4.1: Merkmalsdefinition „gilt für … Mitgliedschaft“,
 * Merkmalswert „Anker: Partner* (bzw. Mitgliedschaft)“). Beispiel: „Beitritt über Schulfest“, das zur
 * einen Mitgliedschaft gehört und nach einem Wiedereintritt nicht für die neue gilt.
 *
 *   merkmalsdefinition.gilt_fuer   zusätzlich „mitgliedschaft“
 *   merkmalswert.mitgliedschaft_id Träger ist genau eins: Partner oder Mitgliedschaft
 *
 * Rechte und Protokoll der Tabellen gelten schon; die neue Spalte erbt sie.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE merkmalsdefinition DROP CONSTRAINT merkmalsdefinition_gilt_fuer_check');
        DB::statement("ALTER TABLE merkmalsdefinition ADD CONSTRAINT merkmalsdefinition_gilt_fuer_check
            CHECK (gilt_fuer IN ('person', 'organisation', 'beide', 'mitgliedschaft'))");

        DB::statement(<<<'SQL'
            ALTER TABLE merkmalswert
                ADD COLUMN mitgliedschaft_id bigint REFERENCES mitgliedschaft (id),
                ALTER COLUMN partner_id DROP NOT NULL,
                ADD CONSTRAINT merkmalswert_ein_traeger CHECK (num_nonnulls(partner_id, mitgliedschaft_id) = 1),
                ADD CONSTRAINT merkmalswert_einmal_je_mitgliedschaft UNIQUE (mitgliedschaft_id, merkmalsdefinition_id)
        SQL);

        // Wie bisher, dazu: Merkmale „für Mitgliedschaften“ nur an einer Mitgliedschaft und umgekehrt
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION merkmalswert_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_definition bigint;
                v_datentyp   text;
                v_gilt_fuer  text;
                v_typ        text;
                v_auswahl    text[];
            BEGIN
                SELECT w.merkmalsdefinition_id, d.datentyp, d.gilt_fuer,
                       CASE WHEN w.mitgliedschaft_id IS NOT NULL THEN 'mitgliedschaft' ELSE p.typ END
                  INTO v_definition, v_datentyp, v_gilt_fuer, v_typ
                  FROM merkmalswert w
                  JOIN merkmalsdefinition d ON d.id = w.merkmalsdefinition_id
                  LEFT JOIN partner p ON p.id = w.partner_id
                 WHERE w.id = NEW.merkmalswert_id;

                IF NOT (v_gilt_fuer = v_typ OR (v_gilt_fuer = 'beide' AND v_typ IN ('person', 'organisation'))) THEN
                    RAISE EXCEPTION 'Dieses Merkmal gilt nur für %.', CASE v_gilt_fuer WHEN 'person' THEN 'Personen'
                        WHEN 'organisation' THEN 'Organisationen' WHEN 'mitgliedschaft' THEN 'Mitgliedschaften' ELSE 'Partner' END
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NOT coalesce((SELECT range_agg(gueltig) FROM merkmalsdefinition_zustand
                                  WHERE merkmalsdefinition_id = v_definition) @> NEW.gueltig, false) THEN
                    RAISE EXCEPTION 'Das Merkmal gilt nicht im ganzen Zeitraum %.', NEW.gueltig USING ERRCODE = 'check_violation';
                END IF;

                IF v_datentyp = 'zahl' AND NEW.wert !~ '^-?[0-9]+(\.[0-9]+)?$' THEN
                    RAISE EXCEPTION 'Keine Zahl: %', NEW.wert USING ERRCODE = 'check_violation';
                ELSIF v_datentyp = 'datum' AND (NEW.wert !~ '^[0-9]{4}-[0-9]{2}-[0-9]{2}$' OR to_char(to_date(NEW.wert, 'YYYY-MM-DD'), 'YYYY-MM-DD') <> NEW.wert) THEN
                    RAISE EXCEPTION 'Kein Datum: %', NEW.wert USING ERRCODE = 'check_violation';
                ELSIF v_datentyp = 'janein' AND NEW.wert NOT IN ('ja', 'nein') THEN
                    RAISE EXCEPTION 'Nur „ja“ oder „nein“: %', NEW.wert USING ERRCODE = 'check_violation';
                ELSIF v_datentyp = 'auswahl' THEN
                    SELECT auswahlwerte INTO v_auswahl FROM merkmalsdefinition_zustand
                     WHERE merkmalsdefinition_id = v_definition AND gueltig @> lower(NEW.gueltig);
                    IF NOT (NEW.wert = ANY (v_auswahl)) THEN
                        RAISE EXCEPTION 'Kein Auswahlwert des Merkmals: %', NEW.wert USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }
};

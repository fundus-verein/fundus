<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use App\Support\Protokoll\Aenderungsart;
use App\Support\Protokoll\Kontext;
use App\Support\Protokoll\Quelle;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Partner einer „So lassen“-Gruppe als Teiltabelle statt als Array (Durchsicht Datenmodell 1.12.2026, 2.12.2026). gemeinsamkeit.partner_ids (bigint[]) war die einzige Stelle im Schema, an der Partner-IDs in einem Array
 * standen: Die Datenbank konnte nicht prüfen, dass es die Partner gibt (AGENTS.md: Integrität in der Datenbank).
 *
 *   gemeinsamkeit_partner   ein Partner einer geprüften Gruppe, Fremdschlüssel auf partner, Index auf partner_id (E-47)
 *
 * Hart in der Datenbank wie vorher:
 *  - Eine Gruppe hat mindestens zwei Partner (vorher CHECK auf cardinality): Trigger am Ende der Transaktion, weil die
 *    Partner erst nach der Gruppe eingefügt werden.
 *  - Die Partner stehen mit der Gruppe fest (vorher: Array unveränderlich, Recht nur anfügen): Partner lassen sich nur
 *    in der Transaktion anfügen, die die Gruppe anlegt (entschieden_am = now(), der Beginn der Transaktion).
 *
 * Bestehende Gruppen werden übernommen (Softwareupdate, protokolliert); danach fällt partner_ids weg. Ältere
 * Protokolleinträge behalten das Array in alt/neu.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE gemeinsamkeit_partner (
                gemeinsamkeit_id bigint NOT NULL REFERENCES gemeinsamkeit (id),
                partner_id       bigint NOT NULL REFERENCES partner (id),
                PRIMARY KEY (gemeinsamkeit_id, partner_id)
            );
            CREATE INDEX gemeinsamkeit_partner_partner_index ON gemeinsamkeit_partner (partner_id);
            COMMENT ON TABLE gemeinsamkeit_partner IS 'Mitglieder: Partner einer als in Ordnung geprüften Gruppe („So lassen“)';

            CREATE FUNCTION gemeinsamkeit_mindestens_zwei() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF (SELECT count(*) FROM gemeinsamkeit_partner WHERE gemeinsamkeit_id = NEW.id) < 2 THEN
                    RAISE EXCEPTION 'Eine Gruppe hat mindestens zwei Partner.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NULL;
            END
            $$;
            CREATE CONSTRAINT TRIGGER gemeinsamkeit_mindestens_zwei AFTER INSERT ON gemeinsamkeit
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION gemeinsamkeit_mindestens_zwei();
        SQL);
        Protokoll::fuehren('gemeinsamkeit_partner', 'gemeinsamkeit_id');
        Rechte::anfuegen('gemeinsamkeit_partner');

        // Bestehende Gruppen übernehmen, bevor der Prüftrigger kommt: Er verlangt „angelegt in dieser Transaktion“,
        // was für alte Gruppen nicht gilt. So muss kein Trigger abgeschaltet werden.
        DB::transaction(function (): void {
            Kontext::vorgang(Aenderungsart::Softwareupdate, Quelle::System, 'Partner der Gemeinsamkeiten als Teiltabelle');
            DB::statement('INSERT INTO gemeinsamkeit_partner (gemeinsamkeit_id, partner_id)
                           SELECT g.id, p.partner_id FROM gemeinsamkeit g, unnest(g.partner_ids) AS p(partner_id) ORDER BY 1, 2');
        });
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION gemeinsamkeit_partner_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM gemeinsamkeit WHERE id = NEW.gemeinsamkeit_id AND entschieden_am = now()) THEN
                    RAISE EXCEPTION 'Die Partner einer geprüften Gruppe stehen mit ihr fest.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER gemeinsamkeit_partner_pruefen BEFORE INSERT ON gemeinsamkeit_partner
                FOR EACH ROW EXECUTE FUNCTION gemeinsamkeit_partner_pruefen();
        SQL);
        DB::statement('ALTER TABLE gemeinsamkeit DROP COLUMN partner_ids');
    }
};

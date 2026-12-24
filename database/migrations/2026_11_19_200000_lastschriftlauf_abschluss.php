<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lastschriftlauf, Schritt 9 (Fachkonzept 8.3, 8.5): Abschluss nach der Widerspruchsfrist.
 *
 * Neues Ereignis „abgeschlossen“ nach „gutgeschrieben“, mit Tag. Die Datenbank lässt es frühestens
 * acht Wochen nach dem Einzugstermin zu: So lange kann der Zahler eine autorisierte Lastschrift
 * ohne Angabe von Gründen zurückgeben (§ 675x Abs. 2 und 4 BGB, SEPA-Regelwerk). Das ist eine
 * gesetzliche Frist und darum kein Vereinsparameter. Eine Rücklastschrift wegen fehlenden
 * Mandats bleibt bis 13 Monate möglich (§ 676b Abs. 2 BGB) und lässt sich auch nach dem
 * Abschluss erfassen. Keine neue Tabelle; Rechte und Protokoll bleiben, wie sie sind.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE lastschriftlauf_ereignis DROP CONSTRAINT lastschriftlauf_ereignis_ereignis_check');
        DB::statement(<<<'SQL'
            ALTER TABLE lastschriftlauf_ereignis ADD CONSTRAINT lastschriftlauf_ereignis_ereignis_check
                CHECK (ereignis IN ('erstellt', 'freigegeben', 'datei_erzeugt', 'eingereicht', 'gutgeschrieben', 'abgeschlossen', 'verworfen'))
        SQL);
        // Der Tag gehört jetzt zur Einreichung und zum Abschluss
        DB::statement('ALTER TABLE lastschriftlauf_ereignis DROP CONSTRAINT lastschriftlauf_ereignis_tag_nur_bei_einreichung');
        DB::statement(<<<'SQL'
            ALTER TABLE lastschriftlauf_ereignis ADD CONSTRAINT lastschriftlauf_ereignis_tag_bei_einreichung_und_abschluss
                CHECK ((ereignis IN ('eingereicht', 'abgeschlossen')) = (tag IS NOT NULL))
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION lastschriftlauf_ereignis_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_status      text;
                v_ersteller   bigint;
                v_faelligkeit date;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('lastschriftlauf'), (NEW.lastschriftlauf_id % 2147483647)::integer);
                v_status := lastschriftlauf_status(NEW.lastschriftlauf_id);
                SELECT erstellt_von, faelligkeit INTO v_ersteller, v_faelligkeit FROM lastschriftlauf WHERE id = NEW.lastschriftlauf_id;
                IF NOT (
                    (v_status IS NULL AND NEW.ereignis = 'erstellt')
                    OR (v_status = 'erstellt' AND NEW.ereignis IN ('freigegeben', 'verworfen'))
                    OR (v_status IN ('freigegeben', 'datei_erzeugt') AND NEW.ereignis IN ('datei_erzeugt', 'verworfen'))
                    OR (v_status = 'datei_erzeugt' AND NEW.ereignis = 'eingereicht')
                    OR (v_status = 'eingereicht' AND NEW.ereignis = 'gutgeschrieben')
                    OR (v_status = 'gutgeschrieben' AND NEW.ereignis = 'abgeschlossen')
                ) THEN
                    RAISE EXCEPTION 'Lastschriftlauf %: „%“ ist nach „%“ nicht möglich.', NEW.lastschriftlauf_id, NEW.ereignis, coalesce(v_status, 'nichts')
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.ereignis = 'freigegeben' AND NOT NEW.ohne_zweitfreigabe AND NEW.von = v_ersteller THEN
                    RAISE EXCEPTION 'Einen Lastschriftlauf gibt eine andere Person frei als die, die ihn erstellt hat (I8, I63).'
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.ereignis = 'datei_erzeugt' AND NOT EXISTS (SELECT FROM lastschriftdatei d WHERE d.lastschriftlauf_id = NEW.lastschriftlauf_id) THEN
                    RAISE EXCEPTION 'Lastschriftlauf %: „Datei erzeugt“ ohne Datei.', NEW.lastschriftlauf_id
                        USING ERRCODE = 'check_violation';
                END IF;
                -- I47: gutgeschrieben erst, wenn jede eingezogene Position eine Zahlung hat
                IF NEW.ereignis = 'gutgeschrieben' AND EXISTS (
                    SELECT FROM lastschriftposition p
                     WHERE p.lastschriftlauf_id = NEW.lastschriftlauf_id AND lastschriftposition_bindet(p.id)
                       AND NOT EXISTS (SELECT FROM zahlung z WHERE z.lastschriftposition_id = p.id)) THEN
                    RAISE EXCEPTION 'Lastschriftlauf %: „gutgeschrieben“ erst, wenn jede Position eine Zahlung hat (I47).', NEW.lastschriftlauf_id
                        USING ERRCODE = 'check_violation';
                END IF;
                -- 8.5: abschließen erst nach der Widerspruchsfrist von acht Wochen ab Einzugstermin
                IF NEW.ereignis = 'abgeschlossen' AND NEW.tag < v_faelligkeit + 56 THEN
                    RAISE EXCEPTION 'Lastschriftlauf %: abschließen frühestens am %, acht Wochen nach dem Einzug (8.5).', NEW.lastschriftlauf_id, to_char(v_faelligkeit + 56, 'DD.MM.YYYY')
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Freitext „Informationen zur Buchung“ (Fachkonzept 10.7, 24.11.2026): eine Erläuterung zur Buchung, z. B.
 * „Beleg 2027-0012 und 2027-0013 sind dieselbe Rechnung, versehentlich doppelt angehängt“. Gegenstück zu
 * „Informationen zum Beleg“ (beleg.beschreibung).
 *
 * Die Spalte ist eine Notiz und gehört nicht zum Buchungsinhalt (Datum, Art, Buchungstext, Zeilen, Umsätze, Belege).
 * Darum bleibt sie auch an einer festgeschriebenen oder stornierten Buchung und in einem abgeschlossenen
 * Geschäftsjahr änderbar, ohne Begründung (24.11.2026). buchung_schuetzen lässt ein Update an einer
 * festgeschriebenen Buchung nur durch, wenn es ausschließlich diese Spalte ändert; alles andere bleibt I19 und I12.
 * Jeder Stand steht im Änderungsprotokoll (buchung ist schon angeschlossen). Rechte: buchung ist schon „schreiben“.
 *
 * Dazu ein Index auf dokumentversion.sha256: Dokumentliste, Buchungsliste und Buchungsdetail zeigen jetzt
 * „gleiche Datei wie …“ (24.11.2026) und suchen dafür je Zeile Versionen mit demselben Fingerabdruck
 * (Messung in docs/technik/datenmodell.md › Indizes).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE buchung ADD COLUMN beschreibung text CHECK (btrim(beschreibung) <> '')");
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION buchung_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                jahr      record;
                vorjahr   record;
            BEGIN
                -- Nur die Notiz „Informationen zur Buchung“ geändert: immer erlaubt (10.7, 24.11.2026).
                -- Vergleich über jsonb ohne die Notiz, damit auch Spalten späterer Migrationen geschützt sind
                IF TG_OP = 'UPDATE' AND (to_jsonb(NEW) - 'beschreibung') = (to_jsonb(OLD) - 'beschreibung') THEN
                    RETURN NEW;
                END IF;

                IF TG_OP IN ('UPDATE', 'DELETE') AND OLD.status = 'festgeschrieben' THEN
                    RAISE EXCEPTION 'Buchung % ist festgeschrieben und lässt sich nur noch stornieren (I19).', OLD.id
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                SELECT bezeichnung, status, zeitraum INTO jahr FROM geschaeftsjahr WHERE id = NEW.geschaeftsjahr_id;
                IF NOT jahr.zeitraum @> NEW.buchungsdatum THEN
                    RAISE EXCEPTION 'Das Buchungsdatum % liegt nicht im Geschäftsjahr %.', to_char(NEW.buchungsdatum, 'DD.MM.YYYY'), jahr.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                IF jahr.status = 'abgeschlossen' THEN
                    RAISE EXCEPTION 'Geschäftsjahr % ist abgeschlossen (I12).', jahr.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.vorjahreskorrektur_von IS NOT NULL THEN
                    SELECT j.zeitraum INTO vorjahr
                      FROM buchung b JOIN geschaeftsjahr j ON j.id = b.geschaeftsjahr_id
                     WHERE b.id = NEW.vorjahreskorrektur_von;
                    IF upper(vorjahr.zeitraum) > lower(jahr.zeitraum) THEN
                        RAISE EXCEPTION 'Eine Vorjahreskorrektur verweist auf eine Buchung aus einem früheren Geschäftsjahr.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;
            SQL);
        DB::statement('CREATE INDEX dokumentversion_sha256_index ON dokumentversion (sha256)');
    }

    /** buchung_schuetzen wie in 2026_11_17_170000_create_kontoumsatz_buchung */
    public function down(): void
    {
        DB::statement('DROP INDEX dokumentversion_sha256_index');
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION buchung_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                jahr      record;
                vorjahr   record;
            BEGIN
                IF TG_OP IN ('UPDATE', 'DELETE') AND OLD.status = 'festgeschrieben' THEN
                    RAISE EXCEPTION 'Buchung % ist festgeschrieben und lässt sich nur noch stornieren (I19).', OLD.id
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                SELECT bezeichnung, status, zeitraum INTO jahr FROM geschaeftsjahr WHERE id = NEW.geschaeftsjahr_id;
                IF NOT jahr.zeitraum @> NEW.buchungsdatum THEN
                    RAISE EXCEPTION 'Das Buchungsdatum % liegt nicht im Geschäftsjahr %.', to_char(NEW.buchungsdatum, 'DD.MM.YYYY'), jahr.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                IF jahr.status = 'abgeschlossen' THEN
                    RAISE EXCEPTION 'Geschäftsjahr % ist abgeschlossen (I12).', jahr.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.vorjahreskorrektur_von IS NOT NULL THEN
                    SELECT j.zeitraum INTO vorjahr
                      FROM buchung b JOIN geschaeftsjahr j ON j.id = b.geschaeftsjahr_id
                     WHERE b.id = NEW.vorjahreskorrektur_von;
                    IF upper(vorjahr.zeitraum) > lower(jahr.zeitraum) THEN
                        RAISE EXCEPTION 'Eine Vorjahreskorrektur verweist auf eine Buchung aus einem früheren Geschäftsjahr.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;
            SQL);
        DB::statement('ALTER TABLE buchung DROP COLUMN beschreibung');
    }
};

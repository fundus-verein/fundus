<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eigenbeleg als PDF (Fachkonzept 10.6, 23.11.2026): Fundus setzt zu jedem Eigenbeleg ein Blatt und legt
 * es als Dokument der Art „Systembeleg“ ab (App\Kassenbuch\Eigenbelegdruck). Für Eigenbelege von vorher holt der
 * Zeitplan das nach (fundus:eigenbelege-nacherstellen), auch wenn die Buchung schon festgeschrieben ist.
 *
 * Dafür lockert beleg_schuetzen I19 an genau einer Stelle: An einem Eigenbeleg ohne Datei darf dokument_id
 * einmal gesetzt werden, wenn sonst nichts geändert wird und das Dokument ein vom System erzeugter
 * Systembeleg ist. Inhaltlich ändert sich nichts; das Blatt zeigt nur die schon erfassten Angaben.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION beleg_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                jahr record;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Belege werden nicht gelöscht; ein irrtümlicher Beleg wird storniert und behält seine Nummer (I20).'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF TG_OP = 'INSERT' THEN
                    SELECT bezeichnung, status INTO jahr FROM geschaeftsjahr WHERE id = NEW.geschaeftsjahr_id;
                    IF jahr.status = 'abgeschlossen' THEN
                        RAISE EXCEPTION 'Geschäftsjahr % ist abgeschlossen (I12).', jahr.bezeichnung
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.bestaetigt_von IS NOT NULL OR NEW.storniert_am IS NOT NULL THEN
                        RAISE EXCEPTION 'Bestätigung und Storno kommen nach dem Anlegen.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                -- Nummer, Jahr, Art und Herkunft ändern sich nie
                IF (NEW.id, NEW.geschaeftsjahr_id, NEW.belegnummer, NEW.belegart, NEW.eigenbeleg_begruendung,
                    NEW.ohne_zweitfreigabe, NEW.angelegt_von, NEW.angelegt_am)
                   IS DISTINCT FROM
                   (OLD.id, OLD.geschaeftsjahr_id, OLD.belegnummer, OLD.belegart, OLD.eigenbeleg_begruendung,
                    OLD.ohne_zweitfreigabe, OLD.angelegt_von, OLD.angelegt_am) THEN
                    RAISE EXCEPTION 'Nummer, Geschäftsjahr und Art eines Belegs ändern sich nicht (I20).'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF OLD.storniert_am IS NOT NULL THEN
                    RAISE EXCEPTION 'Beleg % ist storniert und ändert sich nicht mehr.', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.bestaetigt_von IS NOT NULL AND (NEW.bestaetigt_von, NEW.bestaetigt_am) IS DISTINCT FROM (OLD.bestaetigt_von, OLD.bestaetigt_am) THEN
                    RAISE EXCEPTION 'Der Eigenbeleg ist schon bestätigt.'
                        USING ERRCODE = 'check_violation';
                END IF;

                -- Was eine zweite Person bestätigt hat, bleibt so (I63)
                IF OLD.bestaetigt_von IS NOT NULL
                   AND (NEW.belegdatum, NEW.aussteller, NEW.betrag) IS DISTINCT FROM (OLD.belegdatum, OLD.aussteller, OLD.betrag) THEN
                    RAISE EXCEPTION 'Ein bestätigter Eigenbeleg ändert sich nicht mehr.'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.storniert_am IS NOT NULL AND EXISTS (SELECT 1 FROM belegverknuepfung WHERE beleg_id = OLD.id) THEN
                    RAISE EXCEPTION 'Beleg % ist noch mit einer Buchung verknüpft; erst die Verknüpfung lösen.', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;

                -- I19: Der Beleg einer festgeschriebenen Buchung bleibt, wie er ist. Nur der
                -- physische Ablageort darf sich ändern (der Ordner zieht um), und ein Eigenbeleg ohne Datei
                -- bekommt einmal sein von Fundus erzeugtes PDF (Systembeleg, 10.6), das nur seine Angaben zeigt.
                IF (NEW.belegdatum, NEW.aussteller, NEW.betrag, NEW.dokument_id, NEW.bestaetigt_von)
                   IS DISTINCT FROM (OLD.belegdatum, OLD.aussteller, OLD.betrag, OLD.dokument_id, OLD.bestaetigt_von)
                   AND NOT (OLD.belegart = 'eigenbeleg' AND OLD.dokument_id IS NULL AND NEW.dokument_id IS NOT NULL
                            AND (NEW.belegdatum, NEW.aussteller, NEW.betrag, NEW.bestaetigt_von)
                                IS NOT DISTINCT FROM (OLD.belegdatum, OLD.aussteller, OLD.betrag, OLD.bestaetigt_von)
                            AND EXISTS (SELECT 1 FROM dokument d WHERE d.id = NEW.dokument_id
                                          AND d.eingangsweg = 'System' AND d.dokumentart = 'systembeleg'))
                   AND EXISTS (SELECT 1 FROM belegverknuepfung v JOIN buchung b ON b.id = v.buchung_id
                                WHERE v.beleg_id = OLD.id AND b.status = 'festgeschrieben') THEN
                    RAISE EXCEPTION 'Beleg % gehört zu einer festgeschriebenen Buchung und ändert sich nicht mehr (I19).', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION beleg_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                jahr record;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Belege werden nicht gelöscht; ein irrtümlicher Beleg wird storniert und behält seine Nummer (I20).'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF TG_OP = 'INSERT' THEN
                    SELECT bezeichnung, status INTO jahr FROM geschaeftsjahr WHERE id = NEW.geschaeftsjahr_id;
                    IF jahr.status = 'abgeschlossen' THEN
                        RAISE EXCEPTION 'Geschäftsjahr % ist abgeschlossen (I12).', jahr.bezeichnung
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.bestaetigt_von IS NOT NULL OR NEW.storniert_am IS NOT NULL THEN
                        RAISE EXCEPTION 'Bestätigung und Storno kommen nach dem Anlegen.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                -- Nummer, Jahr, Art und Herkunft ändern sich nie
                IF (NEW.id, NEW.geschaeftsjahr_id, NEW.belegnummer, NEW.belegart, NEW.eigenbeleg_begruendung,
                    NEW.ohne_zweitfreigabe, NEW.angelegt_von, NEW.angelegt_am)
                   IS DISTINCT FROM
                   (OLD.id, OLD.geschaeftsjahr_id, OLD.belegnummer, OLD.belegart, OLD.eigenbeleg_begruendung,
                    OLD.ohne_zweitfreigabe, OLD.angelegt_von, OLD.angelegt_am) THEN
                    RAISE EXCEPTION 'Nummer, Geschäftsjahr und Art eines Belegs ändern sich nicht (I20).'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF OLD.storniert_am IS NOT NULL THEN
                    RAISE EXCEPTION 'Beleg % ist storniert und ändert sich nicht mehr.', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.bestaetigt_von IS NOT NULL AND (NEW.bestaetigt_von, NEW.bestaetigt_am) IS DISTINCT FROM (OLD.bestaetigt_von, OLD.bestaetigt_am) THEN
                    RAISE EXCEPTION 'Der Eigenbeleg ist schon bestätigt.'
                        USING ERRCODE = 'check_violation';
                END IF;

                -- Was eine zweite Person bestätigt hat, bleibt so (I63)
                IF OLD.bestaetigt_von IS NOT NULL
                   AND (NEW.belegdatum, NEW.aussteller, NEW.betrag) IS DISTINCT FROM (OLD.belegdatum, OLD.aussteller, OLD.betrag) THEN
                    RAISE EXCEPTION 'Ein bestätigter Eigenbeleg ändert sich nicht mehr.'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.storniert_am IS NOT NULL AND EXISTS (SELECT 1 FROM belegverknuepfung WHERE beleg_id = OLD.id) THEN
                    RAISE EXCEPTION 'Beleg % ist noch mit einer Buchung verknüpft; erst die Verknüpfung lösen.', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;

                -- I19: Der Beleg einer festgeschriebenen Buchung bleibt, wie er ist. Nur der
                -- physische Ablageort darf sich ändern (der Ordner zieht um).
                IF (NEW.belegdatum, NEW.aussteller, NEW.betrag, NEW.dokument_id, NEW.bestaetigt_von)
                   IS DISTINCT FROM (OLD.belegdatum, OLD.aussteller, OLD.betrag, OLD.dokument_id, OLD.bestaetigt_von)
                   AND EXISTS (SELECT 1 FROM belegverknuepfung v JOIN buchung b ON b.id = v.buchung_id
                                WHERE v.beleg_id = OLD.id AND b.status = 'festgeschrieben') THEN
                    RAISE EXCEPTION 'Beleg % gehört zu einer festgeschriebenen Buchung und ändert sich nicht mehr (I19).', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }
};

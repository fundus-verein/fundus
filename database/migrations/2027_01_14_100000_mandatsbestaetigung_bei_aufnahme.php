<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mandatsbestätigung mit Vorabankündigung bei der Aufnahme (Fachkonzept 8.1, 8.3 Schritt 4; 20.11.2026).
 *
 * Wer ein neues Mitglied mit SEPA-Mandat aufnimmt, kann ihm gleich eine Begrüßung mit Mandatsbestätigung
 * schicken. Sie nennt Betrag und Termin des Einzugs und ist damit zugleich eine Vorabankündigung.
 * Entschieden ist, dass sie als Dauerankündigung zählt: Der nächste Lastschriftlauf kündigt nur neu an,
 * wenn sich Betrag, Termin (Tag und Monat) oder Bankverbindung geändert haben.
 *
 *   kommunikationszweck „mandatsbestaetigung“   eigener Zweck für Kanalwahl und Vorlagen, Pflichtkommunikation
 *                                               aus dem Mitgliedschaftsverhältnis (keine Einwilligung nötig)
 *   vorabankuendigung.lastschriftlauf_id        darf leer sein: Ankündigung ohne Lauf, bei der Aufnahme
 *
 * Hart in der Datenbank: Ohne Lauf gibt es nur Dauerankündigungen, und nur für ein Beitragsmandat, das am
 * Termin aktiv ist und genau diese Bankverbindung hat. Den Betrag (Jahresbeitrag der Vereinbarung) prüft
 * der Dienst, weil er aus der Beitragsvereinbarung und den Beitragssätzen folgt. Für Ankündigungen eines
 * Laufs bleibt die bisherige Prüfung unverändert. Protokoll und Rechte (anfügen) gelten für die Tabelle schon.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::insert(
            'insert into kommunikationszweck (schluessel, bezeichnung, pflicht, einwilligung_noetig, einwilligungszweck, kanaele, standardkanal)
             values (?, ?, ?, ?, ?, ?::text[], ?)',
            ['mandatsbestaetigung', 'Begrüßung mit Mandatsbestätigung', true, 'nie', null, '{email,brief}', 'email'],
        );

        DB::statement('ALTER TABLE vorabankuendigung ALTER COLUMN lastschriftlauf_id DROP NOT NULL');
        DB::statement("ALTER TABLE vorabankuendigung ADD CONSTRAINT vorabankuendigung_ohne_lauf_nur_dauer CHECK (lastschriftlauf_id IS NOT NULL OR art = 'dauer')");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION vorabankuendigung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_status text;
                v_faelligkeit date;
                v_summe numeric;
            BEGIN
                -- Ohne Lauf (Mandatsbestätigung bei der Aufnahme): aktives Beitragsmandat mit dieser Bankverbindung am Termin
                IF NEW.lastschriftlauf_id IS NULL THEN
                    IF NOT EXISTS (SELECT FROM sepa_mandat m JOIN sepa_mandat_zustand z ON z.sepa_mandat_id = m.id
                                    WHERE m.id = NEW.sepa_mandat_id AND m.zweck = 'beitrag' AND m.erteilt_am <= NEW.termin
                                      AND z.gueltig @> NEW.termin AND z.status = 'aktiv' AND z.bankverbindung_id = NEW.bankverbindung_id) THEN
                        RAISE EXCEPTION 'Vorabankündigung ohne Lauf: Das Mandat ist am % kein aktives Beitragsmandat mit dieser Bankverbindung.', to_char(NEW.termin, 'DD.MM.YYYY')
                            USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                v_status := lastschriftlauf_status(NEW.lastschriftlauf_id);
                IF v_status NOT IN ('freigegeben', 'datei_erzeugt') THEN
                    RAISE EXCEPTION 'Lastschriftlauf %: Vorabankündigung nur nach der Freigabe und vor der Einreichung (Status %).', NEW.lastschriftlauf_id, v_status
                        USING ERRCODE = 'check_violation';
                END IF;
                SELECT faelligkeit INTO v_faelligkeit FROM lastschriftlauf WHERE id = NEW.lastschriftlauf_id;
                IF NEW.termin <> v_faelligkeit THEN
                    RAISE EXCEPTION 'Vorabankündigung: Termin % ist nicht der Einzugstermin des Laufs (%).', NEW.termin, v_faelligkeit
                        USING ERRCODE = 'check_violation';
                END IF;
                SELECT sum(p.betrag) INTO v_summe FROM lastschriftposition p
                 WHERE p.lastschriftlauf_id = NEW.lastschriftlauf_id AND p.sepa_mandat_id = NEW.sepa_mandat_id
                   AND lastschriftposition_bindet(p.id);
                IF v_summe IS NULL OR v_summe <> NEW.betrag THEN
                    RAISE EXCEPTION 'Vorabankündigung: Betrag % passt nicht zu den Positionen des Mandats im Lauf (%).', NEW.betrag, coalesce(v_summe, 0)
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT FROM sepa_mandat_zustand z WHERE z.sepa_mandat_id = NEW.sepa_mandat_id
                                 AND z.gueltig @> NEW.termin AND z.bankverbindung_id = NEW.bankverbindung_id) THEN
                    RAISE EXCEPTION 'Vorabankündigung: Die Bankverbindung ist am Einzugstermin nicht die des Mandats.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }
};

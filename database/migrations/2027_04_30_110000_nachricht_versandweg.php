<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Versandweg einer Nachricht im Ausgang ändern (Fachkonzept 11.3; 4.12.2026, Ergänzung zu E-48).
 *
 *   nachricht_bearbeitung.kanal_vorher   bei einem Wechsel des Versandwegs der Kanal davor (email oder brief), sonst
 *                                        leer. Wer wann gewechselt hat, steht damit wie jede Bearbeitung fest; mit
 *                                        zweiter Person gibt auch hier keiner der Bearbeitenden frei.
 *   nachricht                            Kanal, Ziel und Vorlage ändern sich nur mit diesem Vermerk in derselben
 *                                        Transaktion, nur offen im Ausgang und nur zum anderen Kanal. Betreff und
 *                                        Inhalt setzt Fundus dabei für den neuen Weg neu. Die Fassung davor hält das
 *                                        Änderungsprotokoll.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE nachricht_bearbeitung ADD COLUMN kanal_vorher text CHECK (kanal_vorher IN ('email', 'brief'));

            CREATE OR REPLACE FUNCTION pruefe_nachricht_bearbeiten() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_erlaubt text[] := ARRAY['betreff', 'inhalt_html', 'inhalt_text', 'inhalt_satz', 'quelltext', 'vorlage_fassung_id', 'eigener_text'];
                v_wechsel boolean := NEW.kanal IS DISTINCT FROM OLD.kanal OR NEW.ziel IS DISTINCT FROM OLD.ziel;
            BEGIN
                IF v_wechsel THEN
                    v_erlaubt := v_erlaubt || ARRAY['kanal', 'ziel'];
                END IF;
                IF to_jsonb(NEW) - v_erlaubt IS DISTINCT FROM to_jsonb(OLD) - v_erlaubt THEN
                    RAISE EXCEPTION 'An einer Nachricht ändern sich nur Betreff und Inhalt.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT v_wechsel THEN
                    PERFORM 1 FROM nachricht_neufassung WHERE nachricht_id = OLD.id AND freigegeben_am IS NULL AND neu_am = now() FOR SHARE;
                    IF FOUND THEN
                        RETURN NEW;
                    END IF;
                    IF NEW.vorlage_fassung_id IS DISTINCT FROM OLD.vorlage_fassung_id OR NEW.eigener_text IS DISTINCT FROM OLD.eigener_text THEN
                        RAISE EXCEPTION 'Die Vorlage einer Nachricht wechselt nur bei der Neufassung oder mit dem Versandweg.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                -- Sperrt gegen eine gleichzeitige Freigabe
                PERFORM 1 FROM nachricht_ausgang WHERE nachricht_id = OLD.id AND entschieden_am IS NULL FOR SHARE;
                IF NOT FOUND THEN
                    RAISE EXCEPTION 'Die Nachricht liegt nicht (mehr) offen im Ausgang und bleibt unverändert.' USING ERRCODE = 'check_violation';
                END IF;
                IF v_wechsel AND (NEW.kanal = OLD.kanal OR NOT EXISTS (
                        SELECT 1 FROM nachricht_bearbeitung WHERE nachricht_id = OLD.id AND bearbeitet_am = now() AND kanal_vorher = OLD.kanal)) THEN
                    RAISE EXCEPTION 'Der Versandweg wechselt nur zum anderen Kanal und mit dem Vermerk, wer ihn gewechselt hat.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM nachricht_bearbeitung WHERE nachricht_id = OLD.id AND bearbeitet_am = now()) THEN
                    RAISE EXCEPTION 'Eine Bearbeitung braucht den Vermerk, wer sie vorgenommen hat.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);

        DB::statement('GRANT UPDATE (kanal, ziel) ON TABLE fundus.nachricht TO '.Rechte::ANWENDUNG);
    }
};

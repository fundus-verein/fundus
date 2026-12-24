<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rückwirkende Änderungen am Beitrag (Fachkonzept 7.6).
 *
 *   beitragskorrektur        die Entscheidung über einen Klärungsfall: Für Mitgliedschaft, Beitragsart
 *                            und Beitragsjahr weicht der heute berechnete Beitrag (soll) von dem ab,
 *                            was erhoben ist (ist). Die Kasse entscheidet: Nachforderung (neue Forderung
 *                            über die Differenz), Erstattung (Gutschriften über die Differenz) oder
 *                            Verzicht (mit Begründung, es bleibt beim erhobenen Betrag).
 *   gutschrift.beitragskorrektur_id   die Gutschriften einer Erstattung.
 *
 * Bestehende Forderungen werden nie verändert; so bleibt jeder Kontostand erklärbar.
 *
 * Neu und hart in der Datenbank: Eine Gutschrift ist höchstens so hoch wie der noch offene Betrag
 * (Betrag minus Gutschriften minus gültige Zahlungen). Bisher galt nur „höchstens der Betrag“; dann
 * konnte eine Gutschrift neben einer Zahlung eine Überzahlung erzeugen, die nirgends steht. Was schon
 * bezahlt ist, kommt erst über Zahlung aufheben und Guthaben (7.10) zurück.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE beitragskorrektur (
                id                bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mitgliedschaft_id bigint        NOT NULL REFERENCES mitgliedschaft (id),
                beitragsart_id    bigint        NOT NULL REFERENCES beitragsart (id),
                beitragsjahr      integer       NOT NULL CHECK (beitragsjahr BETWEEN 2000 AND 2999),
                soll              numeric(10,2) NOT NULL CHECK (soll >= 0),
                ist               numeric(10,2) NOT NULL,
                entscheidung      text          NOT NULL CHECK (entscheidung IN ('nachforderung', 'erstattung', 'verzicht')),
                grund             text          NOT NULL CHECK (btrim(grund) <> ''),
                forderung_id      bigint        UNIQUE REFERENCES forderung (id),
                entschieden_von   bigint        NOT NULL REFERENCES users (id),
                entschieden_am    timestamptz   NOT NULL DEFAULT now(),
                CONSTRAINT beitragskorrektur_differenz CHECK (soll <> ist),
                CONSTRAINT beitragskorrektur_richtung CHECK (
                    (entscheidung = 'nachforderung' AND soll > ist) OR (entscheidung = 'erstattung' AND soll < ist) OR entscheidung = 'verzicht'),
                CONSTRAINT beitragskorrektur_forderung_nur_bei_nachforderung CHECK ((entscheidung = 'nachforderung') = (forderung_id IS NOT NULL))
            )
        SQL);
        // Die Klärungsliste liest die Entscheidungen je Mitgliedschaft, Art und Jahr
        DB::statement('CREATE INDEX beitragskorrektur_fall_index ON beitragskorrektur (mitgliedschaft_id, beitragsart_id, beitragsjahr)');

        DB::statement('ALTER TABLE gutschrift ADD COLUMN beitragskorrektur_id bigint REFERENCES beitragskorrektur (id)');
        DB::statement('ALTER TABLE gutschrift ADD CONSTRAINT gutschrift_ein_anlass CHECK (beitragslauf_storno_id IS NULL OR beitragskorrektur_id IS NULL)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION gutschrift_hoechstens_forderung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_offen numeric;
            BEGIN
                -- Je Forderung nacheinander, damit zwei gleichzeitige Gutschriften nicht beide durchgehen
                PERFORM pg_advisory_xact_lock(hashtext('gutschrift'), (NEW.forderung_id % 2147483647)::integer);
                SELECT f.betrag - coalesce((SELECT sum(g.betrag) FROM gutschrift g WHERE g.forderung_id = f.id), 0)
                                - coalesce((SELECT sum(z.betrag) FROM zahlung z WHERE z.forderung_id = f.id
                                             AND NOT EXISTS (SELECT FROM zahlung_aufhebung a WHERE a.zahlung_id = z.id)), 0)
                  INTO v_offen FROM forderung f WHERE f.id = NEW.forderung_id;
                IF NEW.betrag > v_offen THEN
                    RAISE EXCEPTION 'Von der Forderung % sind nur noch % € offen; eine Gutschrift über % € geht nicht. Bezahltes kommt über Zahlung aufheben und Guthaben zurück.',
                        NEW.forderung_id, v_offen, NEW.betrag USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);

        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON beitragskorrektur FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        Protokoll::fuehren('beitragskorrektur');
        Rechte::anfuegen('beitragskorrektur');
    }
};

<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Guthaben aus Überzahlungen (Fachkonzept 7.10, 7.5).
 *
 *   guthaben             der Teil eines Eingangs, den keine Forderung braucht, als Guthaben des
 *                        Zahlers (Partner). Es wird mit seinen nächsten Forderungen verrechnet.
 *   guthaben_aufhebung   hebt ein Guthaben mit Grund auf (falsch vermerkt), solange nichts davon
 *                        verrechnet ist. Rückzahlung und Umwidmung als Spende folgen mit Auszahlung
 *                        und Spenden.
 *   zahlung.guthaben_id  eine Verrechnung ist eine Zahlung aus demselben Eingang, die das Guthaben
 *                        aufbraucht; so bleibt jede bezahlte Forderung an ihrem Kontoumsatz.
 *
 * Hart in der Datenbank: Zahlungen ohne Guthaben plus Guthaben eines Eingangs zusammen höchstens
 * sein Betrag; Verrechnungen eines Guthabens zusammen höchstens das Guthaben und nur mit
 * Forderungen desselben Partners. Beides unveränderlich (Trigger unveraenderlich, Rechte anfügen).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE guthaben (
                id             bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id     bigint        NOT NULL REFERENCES partner (id),
                kontoumsatz_id bigint        NOT NULL REFERENCES kontoumsatz (id),
                betrag         numeric(10,2) NOT NULL CHECK (betrag > 0),
                bemerkung      text,
                angelegt_von   bigint        NOT NULL REFERENCES users (id),
                angelegt_am    timestamptz   NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE INDEX guthaben_partner_index ON guthaben (partner_id)');
        DB::statement('CREATE INDEX guthaben_kontoumsatz_index ON guthaben (kontoumsatz_id)');

        DB::statement(<<<'SQL'
            CREATE TABLE guthaben_aufhebung (
                id             bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                guthaben_id    bigint      NOT NULL UNIQUE REFERENCES guthaben (id),
                grund          text        NOT NULL CHECK (btrim(grund) <> ''),
                aufgehoben_von bigint      NOT NULL REFERENCES users (id),
                aufgehoben_am  timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement('ALTER TABLE zahlung ADD COLUMN guthaben_id bigint REFERENCES guthaben (id)');
        DB::statement('ALTER TABLE zahlung ADD CONSTRAINT zahlung_guthaben_nicht_bei_lastschrift CHECK (guthaben_id IS NULL OR lastschriftposition_id IS NULL)');
        DB::statement('CREATE INDEX zahlung_guthaben_index ON zahlung (guthaben_id) WHERE guthaben_id IS NOT NULL');

        $this->regeln();

        foreach (['guthaben', 'guthaben_aufhebung'] as $tabelle) {
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
            Protokoll::fuehren($tabelle);
            Rechte::anfuegen($tabelle);
        }
    }

    private function regeln(): void
    {
        DB::unprepared(<<<'SQL'
            -- Was ein Eingang schon hergegeben hat: Zahlungen ohne Guthaben plus gültige Guthaben
            CREATE FUNCTION kontoumsatz_vergeben(p_umsatz bigint) RETURNS numeric
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT coalesce((SELECT sum(z.betrag) FROM zahlung z WHERE z.kontoumsatz_id = p_umsatz AND z.guthaben_id IS NULL
                                   AND NOT EXISTS (SELECT FROM zahlung_aufhebung a WHERE a.zahlung_id = z.id)), 0)
                     + coalesce((SELECT sum(g.betrag) FROM guthaben g WHERE g.kontoumsatz_id = p_umsatz
                                   AND NOT EXISTS (SELECT FROM guthaben_aufhebung a WHERE a.guthaben_id = g.id)), 0)
            $$;

            -- Was von einem Guthaben noch übrig ist (0, wenn aufgehoben)
            CREATE FUNCTION guthaben_rest(p_guthaben bigint) RETURNS numeric
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT CASE WHEN EXISTS (SELECT FROM guthaben_aufhebung a WHERE a.guthaben_id = g.id) THEN 0
                            ELSE g.betrag - coalesce((SELECT sum(z.betrag) FROM zahlung z WHERE z.guthaben_id = g.id
                                                       AND NOT EXISTS (SELECT FROM zahlung_aufhebung a WHERE a.zahlung_id = z.id)), 0) END
                  FROM guthaben g WHERE g.id = p_guthaben
            $$;

            CREATE FUNCTION guthaben_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_umsatz numeric;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('zahlung_umsatz'), (NEW.kontoumsatz_id % 2147483647)::integer);
                SELECT betrag INTO v_umsatz FROM kontoumsatz WHERE id = NEW.kontoumsatz_id;
                IF v_umsatz <= 0 THEN
                    RAISE EXCEPTION 'Ein Guthaben entsteht aus einem Eingang, nicht aus einer Abbuchung.' USING ERRCODE = 'check_violation';
                END IF;
                IF kontoumsatz_vergeben(NEW.kontoumsatz_id) + NEW.betrag > v_umsatz THEN
                    RAISE EXCEPTION 'Aus dem Umsatz % sind schon % € vergeben; % € Guthaben passen nicht mehr hinein.',
                        NEW.kontoumsatz_id, kontoumsatz_vergeben(NEW.kontoumsatz_id), NEW.betrag USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER guthaben_pruefen
                BEFORE INSERT ON guthaben
                FOR EACH ROW EXECUTE FUNCTION guthaben_pruefen();

            CREATE FUNCTION guthaben_aufhebung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF EXISTS (SELECT FROM zahlung z WHERE z.guthaben_id = NEW.guthaben_id
                             AND NOT EXISTS (SELECT FROM zahlung_aufhebung a WHERE a.zahlung_id = z.id)) THEN
                    RAISE EXCEPTION 'Vom Guthaben ist schon etwas verrechnet; zuerst die Verrechnung aufheben.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER guthaben_aufhebung_pruefen
                BEFORE INSERT ON guthaben_aufhebung
                FOR EACH ROW EXECUTE FUNCTION guthaben_aufhebung_pruefen();

            -- Zahlung: wie bisher, dazu Verrechnung aus einem Guthaben
            CREATE OR REPLACE FUNCTION zahlung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_umsatz   numeric;
                v_offen    numeric;
                v_guthaben guthaben%ROWTYPE;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('zahlung_forderung'), (NEW.forderung_id % 2147483647)::integer);
                PERFORM pg_advisory_xact_lock(hashtext('zahlung_umsatz'), (NEW.kontoumsatz_id % 2147483647)::integer);
                SELECT betrag INTO v_umsatz FROM kontoumsatz WHERE id = NEW.kontoumsatz_id;
                IF v_umsatz <= 0 THEN
                    RAISE EXCEPTION 'Eine Zahlung kommt aus einem Eingang, nicht aus einer Abbuchung.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.guthaben_id IS NULL THEN
                    IF kontoumsatz_vergeben(NEW.kontoumsatz_id) + NEW.betrag > v_umsatz THEN
                        RAISE EXCEPTION 'Aus dem Umsatz % sind schon % € zugeordnet; % € passen nicht mehr hinein.', NEW.kontoumsatz_id, kontoumsatz_vergeben(NEW.kontoumsatz_id), NEW.betrag
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSE
                    PERFORM pg_advisory_xact_lock(hashtext('guthaben'), (NEW.guthaben_id % 2147483647)::integer);
                    SELECT * INTO v_guthaben FROM guthaben WHERE id = NEW.guthaben_id;
                    IF v_guthaben.kontoumsatz_id <> NEW.kontoumsatz_id THEN
                        RAISE EXCEPTION 'Eine Verrechnung kommt aus dem Eingang ihres Guthabens.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NOT EXISTS (SELECT FROM forderung f WHERE f.id = NEW.forderung_id AND f.schuldner_partner_id = v_guthaben.partner_id) THEN
                        RAISE EXCEPTION 'Ein Guthaben wird nur mit Forderungen desselben Partners verrechnet.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.betrag > guthaben_rest(NEW.guthaben_id) THEN
                        RAISE EXCEPTION 'Vom Guthaben % sind nur noch % € übrig.', NEW.guthaben_id, guthaben_rest(NEW.guthaben_id) USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                SELECT f.betrag - coalesce((SELECT sum(g.betrag) FROM gutschrift g WHERE g.forderung_id = f.id), 0)
                              - coalesce((SELECT sum(z.betrag) FROM zahlung z WHERE z.forderung_id = f.id
                                           AND NOT EXISTS (SELECT FROM zahlung_aufhebung a WHERE a.zahlung_id = z.id)), 0)
                  INTO v_offen FROM forderung f WHERE f.id = NEW.forderung_id;
                IF NEW.betrag > v_offen THEN
                    RAISE EXCEPTION 'Die Forderung % ist nur noch über % € offen.', NEW.forderung_id, v_offen USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.lastschriftposition_id IS NOT NULL AND NOT EXISTS (
                    SELECT FROM lastschriftposition p WHERE p.id = NEW.lastschriftposition_id AND p.forderung_id = NEW.forderung_id
                       AND lastschriftposition_bindet(p.id) AND lastschriftlauf_status(p.lastschriftlauf_id) = 'eingereicht') THEN
                    RAISE EXCEPTION 'Lastschriftzahlung nur für eine eingereichte Position derselben Forderung.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }
};

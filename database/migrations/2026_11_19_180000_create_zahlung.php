<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Zahlungszuordnung (Fachkonzept 7.5, 8.3 Schritt 7, I47): welcher Kontoumsatz welche Forderung
 * mit welchem Betrag bezahlt.
 *
 *   zahlung               Forderung ↔ Kontoumsatz mit Betrag; bei Lastschrift mit der Position.
 *                         Eine Sammelgutschrift erzeugt je eingezogener Position eine Zahlung.
 *                         Später ordnen Überweisungen und Barzahlungen hier zu (7.5).
 *   zahlung_aufhebung     hebt eine Zahlung mit Grund auf (falsch zugeordnet, später
 *                         Rücklastschrift 8.4); die Forderung ist danach wieder offen.
 *
 * Neues Ereignis „gutgeschrieben“ nach „eingereicht“: die Sammelgutschrift ist im Kassenbuch
 * gebucht und zugeordnet; erst jetzt gelten die Forderungen des Laufs als bezahlt (I47).
 *
 * Hart in der Datenbank: Zahlungen einer Forderung zusammen höchstens ihr offener Betrag
 * (Betrag minus Gutschriften), Zahlungen aus einem Umsatz zusammen höchstens dessen Betrag, nur
 * Eingänge (Betrag > 0). Beides unveränderlich (Trigger unveraenderlich, Rechte nur anfügen).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE lastschriftlauf_ereignis DROP CONSTRAINT lastschriftlauf_ereignis_ereignis_check');
        DB::statement(<<<'SQL'
            ALTER TABLE lastschriftlauf_ereignis ADD CONSTRAINT lastschriftlauf_ereignis_ereignis_check
                CHECK (ereignis IN ('erstellt', 'freigegeben', 'datei_erzeugt', 'eingereicht', 'gutgeschrieben', 'verworfen'))
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE zahlung (
                id                     bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                forderung_id           bigint        NOT NULL REFERENCES forderung (id),
                kontoumsatz_id         bigint        NOT NULL REFERENCES kontoumsatz (id),
                betrag                 numeric(10,2) NOT NULL CHECK (betrag > 0),
                zahlweg                text          NOT NULL CHECK (zahlweg IN ('lastschrift', 'ueberweisung', 'bar')),
                lastschriftposition_id bigint        REFERENCES lastschriftposition (id),
                zugeordnet_von         bigint        NOT NULL REFERENCES users (id),
                zugeordnet_am          timestamptz   NOT NULL DEFAULT now(),
                CONSTRAINT zahlung_lastschrift_mit_position CHECK ((zahlweg = 'lastschrift') = (lastschriftposition_id IS NOT NULL))
            )
        SQL);
        DB::statement('CREATE INDEX zahlung_forderung_index ON zahlung (forderung_id)');
        DB::statement('CREATE INDEX zahlung_kontoumsatz_index ON zahlung (kontoumsatz_id)');
        DB::statement('CREATE UNIQUE INDEX zahlung_position_einmal ON zahlung (lastschriftposition_id) WHERE lastschriftposition_id IS NOT NULL');

        DB::statement(<<<'SQL'
            CREATE TABLE zahlung_aufhebung (
                id               bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                zahlung_id       bigint      NOT NULL UNIQUE REFERENCES zahlung (id),
                grund            text        NOT NULL CHECK (btrim(grund) <> ''),
                aufgehoben_von   bigint      NOT NULL REFERENCES users (id),
                aufgehoben_am    timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        $this->regeln();

        foreach (['zahlung', 'zahlung_aufhebung'] as $tabelle) {
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
            Protokoll::fuehren($tabelle);
            Rechte::anfuegen($tabelle);
        }
    }

    private function regeln(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION lastschriftlauf_ereignis_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_status    text;
                v_ersteller bigint;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('lastschriftlauf'), (NEW.lastschriftlauf_id % 2147483647)::integer);
                v_status := lastschriftlauf_status(NEW.lastschriftlauf_id);
                SELECT erstellt_von INTO v_ersteller FROM lastschriftlauf WHERE id = NEW.lastschriftlauf_id;
                IF NOT (
                    (v_status IS NULL AND NEW.ereignis = 'erstellt')
                    OR (v_status = 'erstellt' AND NEW.ereignis IN ('freigegeben', 'verworfen'))
                    OR (v_status IN ('freigegeben', 'datei_erzeugt') AND NEW.ereignis IN ('datei_erzeugt', 'verworfen'))
                    OR (v_status = 'datei_erzeugt' AND NEW.ereignis = 'eingereicht')
                    OR (v_status = 'eingereicht' AND NEW.ereignis = 'gutgeschrieben')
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
                RETURN NEW;
            END
            $$;

            -- Nach einer aufgehobenen Lastschriftzahlung (Rücklastschrift) hält die Position ihre Forderung nicht mehr
            CREATE OR REPLACE FUNCTION lastschriftposition_bindet(p_position bigint) RETURNS boolean
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT coalesce(lastschriftlauf_status(p.lastschriftlauf_id), 'erstellt') <> 'verworfen'
                       AND NOT EXISTS (SELECT FROM lastschriftposition_ausschluss a WHERE a.lastschriftposition_id = p.id)
                       AND NOT EXISTS (SELECT FROM zahlung z JOIN zahlung_aufhebung za ON za.zahlung_id = z.id WHERE z.lastschriftposition_id = p.id)
                  FROM lastschriftposition p WHERE p.id = p_position
            $$;

            -- Zahlung: nur Eingänge, nie mehr als offen bzw. als der Umsatz hergibt
            CREATE FUNCTION zahlung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_umsatz   numeric;
                v_offen    numeric;
                v_genutzt  numeric;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('zahlung_forderung'), (NEW.forderung_id % 2147483647)::integer);
                PERFORM pg_advisory_xact_lock(hashtext('zahlung_umsatz'), (NEW.kontoumsatz_id % 2147483647)::integer);
                SELECT betrag INTO v_umsatz FROM kontoumsatz WHERE id = NEW.kontoumsatz_id;
                IF v_umsatz <= 0 THEN
                    RAISE EXCEPTION 'Eine Zahlung kommt aus einem Eingang, nicht aus einer Abbuchung.' USING ERRCODE = 'check_violation';
                END IF;
                SELECT coalesce(sum(z.betrag), 0) INTO v_genutzt FROM zahlung z
                 WHERE z.kontoumsatz_id = NEW.kontoumsatz_id AND NOT EXISTS (SELECT FROM zahlung_aufhebung a WHERE a.zahlung_id = z.id);
                IF v_genutzt + NEW.betrag > v_umsatz THEN
                    RAISE EXCEPTION 'Aus dem Umsatz % sind schon % € zugeordnet; % € passen nicht mehr hinein.', NEW.kontoumsatz_id, v_genutzt, NEW.betrag
                        USING ERRCODE = 'check_violation';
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

            CREATE TRIGGER zahlung_pruefen
                BEFORE INSERT ON zahlung
                FOR EACH ROW EXECUTE FUNCTION zahlung_pruefen();
        SQL);
    }
};

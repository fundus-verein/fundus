<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lastschriftlauf, Schritte 5 und 6 (Fachkonzept 8.3): Datei erzeugen und Einreichung bestätigen.
 *
 *   lastschriftdatei                 je erzeugter Datei: Format, Nachrichten-ID, Einzugskonto des
 *                                    Vereins, Anzahl, Summe, der Inhalt selbst und sein SHA-256
 *   lastschriftposition_ausschluss   Positionen, die bei der erneuten Prüfung vor der Datei
 *                                    herausgefallen sind, mit Grund (I46). Ihre Forderung ist
 *                                    danach wieder frei für einen späteren Lauf.
 *
 * Neue Ereignisse: „datei_erzeugt“ (nach der Freigabe, auch mehrmals, solange nicht eingereicht)
 * und „eingereicht“ mit dem Tag der Einreichung. Nach der Einreichung lässt sich der Lauf nicht
 * mehr verwerfen. Alles unveränderlich; die Datei steht im Protokoll nur als „(geschützt)“,
 * weil sie die Bankdaten aller Positionen enthält, die schon an den Positionen protokolliert sind.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE lastschriftlauf_ereignis DROP CONSTRAINT lastschriftlauf_ereignis_ereignis_check');
        DB::statement(<<<'SQL'
            ALTER TABLE lastschriftlauf_ereignis
                ADD CONSTRAINT lastschriftlauf_ereignis_ereignis_check
                    CHECK (ereignis IN ('erstellt', 'freigegeben', 'datei_erzeugt', 'eingereicht', 'verworfen')),
                ADD COLUMN tag date,
                ADD CONSTRAINT lastschriftlauf_ereignis_tag_nur_bei_einreichung CHECK ((ereignis = 'eingereicht') = (tag IS NOT NULL))
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE lastschriftdatei (
                id                 bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                lastschriftlauf_id bigint        NOT NULL REFERENCES lastschriftlauf (id),
                format             text          NOT NULL CHECK (format IN ('pain.008.001.08', 'pain.008.001.02')),
                nachricht_id       text          NOT NULL UNIQUE CHECK (char_length(nachricht_id) BETWEEN 1 AND 35),
                geldkonto_id       bigint        NOT NULL REFERENCES geldkonto (id),
                iban               text          NOT NULL,
                bic                text,
                anzahl             integer       NOT NULL CHECK (anzahl > 0),
                summe              numeric(12,2) NOT NULL CHECK (summe > 0),
                inhalt             text          NOT NULL,
                sha256             text          NOT NULL CHECK (sha256 ~ '^[0-9a-f]{64}$'),
                erzeugt_von        bigint        NOT NULL REFERENCES users (id),
                erzeugt_am         timestamptz   NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE INDEX lastschriftdatei_lauf_index ON lastschriftdatei (lastschriftlauf_id)');

        DB::statement(<<<'SQL'
            CREATE TABLE lastschriftposition_ausschluss (
                id                     bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                lastschriftposition_id bigint      NOT NULL UNIQUE REFERENCES lastschriftposition (id),
                grund                  text        NOT NULL CHECK (btrim(grund) <> ''),
                ausgeschlossen_von     bigint      NOT NULL REFERENCES users (id),
                ausgeschlossen_am      timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        $this->regeln();

        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON lastschriftdatei FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON lastschriftposition_ausschluss FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        Protokoll::fuehren('lastschriftdatei', geschuetzt: ['inhalt']);
        Protokoll::fuehren('lastschriftposition_ausschluss');
        Rechte::anfuegen('lastschriftdatei', 'lastschriftposition_ausschluss');
    }

    private function regeln(): void
    {
        DB::unprepared(<<<'SQL'
            -- Reihenfolge der Ereignisse, jetzt mit Datei und Einreichung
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
                RETURN NEW;
            END
            $$;

            -- Eine Position blockiert ihre Forderung, solange ihr Lauf nicht verworfen und sie nicht ausgeschlossen ist
            CREATE FUNCTION lastschriftposition_bindet(p_position bigint) RETURNS boolean
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT coalesce(lastschriftlauf_status(p.lastschriftlauf_id), 'erstellt') <> 'verworfen'
                       AND NOT EXISTS (SELECT FROM lastschriftposition_ausschluss a WHERE a.lastschriftposition_id = p.id)
                  FROM lastschriftposition p WHERE p.id = p_position
            $$;

            CREATE OR REPLACE FUNCTION lastschriftposition_einmal() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('lastschriftposition'), (NEW.forderung_id % 2147483647)::integer);
                IF EXISTS (SELECT FROM lastschriftposition p
                            WHERE p.forderung_id = NEW.forderung_id AND p.lastschriftlauf_id <> NEW.lastschriftlauf_id
                              AND lastschriftposition_bindet(p.id)) THEN
                    RAISE EXCEPTION 'Die Forderung % steht schon in einem anderen Lastschriftlauf.', NEW.forderung_id
                        USING ERRCODE = 'unique_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            -- Bis zur Einreichung keine Gutschrift; danach regelt die Gutschrift der Bank (Schritt 7) das Weitere
            CREATE OR REPLACE FUNCTION gutschrift_nicht_im_lastschriftlauf() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('lastschriftposition'), (NEW.forderung_id % 2147483647)::integer);
                IF EXISTS (SELECT FROM lastschriftposition p
                            WHERE p.forderung_id = NEW.forderung_id AND lastschriftposition_bindet(p.id)
                              AND lastschriftlauf_status(p.lastschriftlauf_id) IN ('erstellt', 'freigegeben', 'datei_erzeugt', 'eingereicht')) THEN
                    RAISE EXCEPTION 'Die Forderung % steht in einem Lastschriftlauf; erst den Lauf verwerfen.', NEW.forderung_id
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            -- Ausschluss nur aus einem freigegebenen Lauf, der noch nicht eingereicht ist
            CREATE FUNCTION lastschriftposition_ausschluss_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_lauf bigint;
            BEGIN
                SELECT lastschriftlauf_id INTO v_lauf FROM lastschriftposition WHERE id = NEW.lastschriftposition_id;
                IF lastschriftlauf_status(v_lauf) NOT IN ('freigegeben', 'datei_erzeugt') THEN
                    RAISE EXCEPTION 'Positionen fallen nur vor der Einreichung eines freigegebenen Laufs heraus.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER lastschriftposition_ausschluss_pruefen
                BEFORE INSERT ON lastschriftposition_ausschluss
                FOR EACH ROW EXECUTE FUNCTION lastschriftposition_ausschluss_pruefen();

            -- Eine Datei nur für einen freigegebenen, nicht eingereichten Lauf
            CREATE FUNCTION lastschriftdatei_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF lastschriftlauf_status(NEW.lastschriftlauf_id) NOT IN ('freigegeben', 'datei_erzeugt') THEN
                    RAISE EXCEPTION 'Eine Lastschriftdatei gibt es nur für einen freigegebenen Lauf vor der Einreichung.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER lastschriftdatei_pruefen
                BEFORE INSERT ON lastschriftdatei
                FOR EACH ROW EXECUTE FUNCTION lastschriftdatei_pruefen();
        SQL);
    }
};

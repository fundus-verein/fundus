<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Lastschriftlauf (Fachkonzept 5.4.4, 8.3): Auswahl, Prüfung und Freigabe.
 *
 *   lastschriftlauf            Kopf: Einzugstermin, Auswahl „fällig bis“, wer, Gläubiger-ID und
 *                              Vereinsname als Momentaufnahme, Anzahl, Summe
 *   lastschriftlauf_ereignis   Status als Folge von Ereignissen (erstellt, freigegeben, verworfen;
 *                              später Datei erzeugt, eingereicht, gutgeschrieben, abgeschlossen)
 *   lastschriftposition        je Forderung eine Position mit Momentaufnahme (G6): Mandatsreferenz,
 *                              Erteilungsdatum, IBAN, BIC, Kontoinhaber, Verwendungszweck, Sequenz
 *
 * Alles unveränderlich (Trigger unveraenderlich, Rechte nur anfügen); der Status ergibt sich aus
 * dem letzten Ereignis. Hart in der Datenbank:
 *   - Freigabe durch eine andere Person als den Ersteller, außer die Freigabe ist für den Tag
 *     abgeschaltet (dann mit Kennzeichen ohne_zweitfreigabe, Nachkontrolle I64) (I8, I63).
 *   - Ereignisse nur in erlaubter Reihenfolge; nach „verworfen“ nichts mehr.
 *   - Eine Forderung steht in höchstens einem nicht verworfenen Lauf.
 *   - Der Verwendungszweck hat höchstens 140 Zeichen (Bankformat, I67).
 *   - Keine Gutschrift auf eine Forderung, die in einem erstellten oder freigegebenen Lauf steht
 *     (sonst würde trotz Gutschrift der volle Betrag eingezogen); erst den Lauf verwerfen.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE lastschriftlauf (
                id              bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                faelligkeit     date          NOT NULL,
                auswahl_bis     date          NOT NULL,
                glaeubiger_id   text          NOT NULL CHECK (btrim(glaeubiger_id) <> ''),
                name_bei_bank   text          NOT NULL CHECK (btrim(name_bei_bank) <> ''),
                anzahl          integer       NOT NULL CHECK (anzahl > 0),
                summe           numeric(12,2) NOT NULL CHECK (summe > 0),
                erstellt_von    bigint        NOT NULL REFERENCES users (id),
                erstellt_am     timestamptz   NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE lastschriftlauf_ereignis (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                lastschriftlauf_id bigint      NOT NULL REFERENCES lastschriftlauf (id),
                ereignis           text        NOT NULL CHECK (ereignis IN ('erstellt', 'freigegeben', 'verworfen')),
                von                bigint      NOT NULL REFERENCES users (id),
                am                 timestamptz NOT NULL DEFAULT now(),
                ohne_zweitfreigabe boolean     NOT NULL DEFAULT false,
                bemerkung          text,
                CONSTRAINT lastschriftlauf_ereignis_ohne_zweit_nur_bei_freigabe CHECK (NOT ohne_zweitfreigabe OR ereignis = 'freigegeben'),
                CONSTRAINT lastschriftlauf_ereignis_verwerfen_begruendet CHECK (ereignis <> 'verworfen' OR nullif(btrim(bemerkung), '') IS NOT NULL)
            )
        SQL);
        DB::statement('CREATE INDEX lastschriftlauf_ereignis_lauf_index ON lastschriftlauf_ereignis (lastschriftlauf_id)');

        DB::statement(<<<'SQL'
            CREATE TABLE lastschriftposition (
                id                 bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                lastschriftlauf_id bigint        NOT NULL REFERENCES lastschriftlauf (id),
                forderung_id       bigint        NOT NULL REFERENCES forderung (id),
                sepa_mandat_id     bigint        NOT NULL REFERENCES sepa_mandat (id),
                betrag             numeric(10,2) NOT NULL CHECK (betrag > 0),
                sequenz            text          NOT NULL CHECK (sequenz IN ('FRST', 'RCUR')),
                mandatsreferenz    text          NOT NULL,
                mandat_erteilt_am  date          NOT NULL,
                iban               text          NOT NULL,
                bic                text,
                kontoinhaber       text          NOT NULL,
                verwendungszweck   text          NOT NULL CHECK (char_length(verwendungszweck) BETWEEN 1 AND 140),
                CONSTRAINT lastschriftposition_einmal_je_lauf UNIQUE (lastschriftlauf_id, forderung_id)
            )
        SQL);
        DB::statement('CREATE INDEX lastschriftposition_forderung_index ON lastschriftposition (forderung_id)');

        $this->regeln();

        foreach (['lastschriftlauf', 'lastschriftlauf_ereignis', 'lastschriftposition'] as $tabelle) {
            // TRUNCATE sperrt schon Protokoll::fuehren
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
            Protokoll::fuehren($tabelle);
            Rechte::anfuegen($tabelle);
        }
    }

    private function regeln(): void
    {
        DB::unprepared(<<<'SQL'
            -- Status eines Laufs = letztes Ereignis
            CREATE FUNCTION lastschriftlauf_status(p_lauf bigint) RETURNS text
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$ SELECT ereignis FROM lastschriftlauf_ereignis WHERE lastschriftlauf_id = p_lauf ORDER BY id DESC LIMIT 1 $$;

            CREATE FUNCTION lastschriftlauf_ereignis_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_status   text;
                v_ersteller bigint;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('lastschriftlauf'), (NEW.lastschriftlauf_id % 2147483647)::integer);
                v_status := lastschriftlauf_status(NEW.lastschriftlauf_id);
                SELECT erstellt_von INTO v_ersteller FROM lastschriftlauf WHERE id = NEW.lastschriftlauf_id;
                IF NOT (
                    (v_status IS NULL AND NEW.ereignis = 'erstellt')
                    OR (v_status = 'erstellt' AND NEW.ereignis IN ('freigegeben', 'verworfen'))
                    OR (v_status = 'freigegeben' AND NEW.ereignis = 'verworfen')
                ) THEN
                    RAISE EXCEPTION 'Lastschriftlauf %: „%“ ist nach „%“ nicht möglich.', NEW.lastschriftlauf_id, NEW.ereignis, coalesce(v_status, 'nichts')
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.ereignis = 'freigegeben' AND NOT NEW.ohne_zweitfreigabe AND NEW.von = v_ersteller THEN
                    RAISE EXCEPTION 'Einen Lastschriftlauf gibt eine andere Person frei als die, die ihn erstellt hat (I8, I63).'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER lastschriftlauf_ereignis_pruefen
                BEFORE INSERT ON lastschriftlauf_ereignis
                FOR EACH ROW EXECUTE FUNCTION lastschriftlauf_ereignis_pruefen();

            -- Eine Forderung steht in höchstens einem Lauf, der nicht verworfen ist
            CREATE FUNCTION lastschriftposition_einmal() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('lastschriftposition'), (NEW.forderung_id % 2147483647)::integer);
                IF EXISTS (SELECT FROM lastschriftposition p
                            WHERE p.forderung_id = NEW.forderung_id AND p.lastschriftlauf_id <> NEW.lastschriftlauf_id
                              AND coalesce(lastschriftlauf_status(p.lastschriftlauf_id), 'erstellt') <> 'verworfen') THEN
                    RAISE EXCEPTION 'Die Forderung % steht schon in einem anderen Lastschriftlauf.', NEW.forderung_id
                        USING ERRCODE = 'unique_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER lastschriftposition_einmal
                BEFORE INSERT ON lastschriftposition
                FOR EACH ROW EXECUTE FUNCTION lastschriftposition_einmal();

            -- Gutschrift nur auf Forderungen, die nicht gerade eingezogen werden
            CREATE FUNCTION gutschrift_nicht_im_lastschriftlauf() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('lastschriftposition'), (NEW.forderung_id % 2147483647)::integer);
                IF EXISTS (SELECT FROM lastschriftposition p
                            WHERE p.forderung_id = NEW.forderung_id
                              AND lastschriftlauf_status(p.lastschriftlauf_id) IN ('erstellt', 'freigegeben')) THEN
                    RAISE EXCEPTION 'Die Forderung % steht in einem Lastschriftlauf; erst den Lauf verwerfen.', NEW.forderung_id
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER gutschrift_nicht_im_lastschriftlauf
                BEFORE INSERT ON gutschrift
                FOR EACH ROW EXECUTE FUNCTION gutschrift_nicht_im_lastschriftlauf();
        SQL);
    }
};

<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ausbuchung uneinbringlicher Forderungen (Fachkonzept 7.10, Freigabe 5.12, I63, I64).
 *
 *   ausbuchung              Ereignis je Forderung: der offene Betrag, der nicht mehr eingefordert wird,
 *                           mit Grund und wahlweise dem Vorstandsbeschluss. Wirksam ist sie
 *                             - mit Beschluss sofort (der Beschluss ist die Entscheidung des Vorstands),
 *                             - ohne Beschluss nach Freigabe durch eine zweite Person (freigabe.ausbuchung an, I63),
 *                             - sonst sofort, gekennzeichnet „ohne Zweitfreigabe“ für die Nachkontrolle (I64).
 *   ausbuchung_entscheidung Freigabe oder Ablehnung durch eine andere Person als die beantragende.
 *   Recht „Ausbuchung freigeben“  Vorgabe: Vorstand und Kasse (wie andere Freigaben im Bereich Finanzen).
 *
 * Die Forderung bleibt unverändert und sichtbar. Geht später doch Geld ein, wird es ihr zugeordnet;
 * die Ausbuchung bleibt als Ereignis stehen. Je Forderung gibt es höchstens eine Ausbuchung, die
 * wirksam ist oder auf Freigabe wartet. Beides unveränderlich und protokolliert.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE ausbuchung (
                id                 bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                forderung_id       bigint        NOT NULL REFERENCES forderung (id),
                betrag             numeric(10,2) NOT NULL CHECK (betrag > 0),
                grund              text          NOT NULL CHECK (btrim(grund) <> ''),
                beschluss_id       bigint        REFERENCES beschluss (id),
                ohne_zweitfreigabe boolean       NOT NULL,
                beantragt_von      bigint        NOT NULL REFERENCES users (id),
                beantragt_am       timestamptz   NOT NULL DEFAULT now(),
                CONSTRAINT ausbuchung_beschluss_braucht_keine_freigabe CHECK (NOT (ohne_zweitfreigabe AND beschluss_id IS NOT NULL))
            )
        SQL);
        DB::statement('CREATE INDEX ausbuchung_forderung_index ON ausbuchung (forderung_id)');

        DB::statement(<<<'SQL'
            CREATE TABLE ausbuchung_entscheidung (
                ausbuchung_id   bigint      PRIMARY KEY REFERENCES ausbuchung (id),
                entscheidung    text        NOT NULL CHECK (entscheidung IN ('freigegeben', 'abgelehnt')),
                bemerkung       text,
                entschieden_von bigint      NOT NULL REFERENCES users (id),
                entschieden_am  timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT ausbuchung_ablehnung_mit_grund CHECK (entscheidung = 'freigegeben' OR btrim(coalesce(bemerkung, '')) <> '')
            )
        SQL);

        DB::unprepared(<<<'SQL'
            -- Stand einer Ausbuchung: wirksam, wartet (auf Freigabe) oder abgelehnt
            CREATE FUNCTION ausbuchung_stand(p_ausbuchung bigint) RETURNS text
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT CASE WHEN a.ohne_zweitfreigabe OR a.beschluss_id IS NOT NULL THEN 'wirksam'
                            WHEN e.entscheidung = 'freigegeben' THEN 'wirksam'
                            WHEN e.entscheidung = 'abgelehnt' THEN 'abgelehnt'
                            ELSE 'wartet' END
                  FROM ausbuchung a LEFT JOIN ausbuchung_entscheidung e ON e.ausbuchung_id = a.id
                 WHERE a.id = p_ausbuchung
            $$;

            CREATE FUNCTION ausbuchung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_offen numeric;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('ausbuchung'), (NEW.forderung_id % 2147483647)::integer);
                IF EXISTS (SELECT FROM ausbuchung a WHERE a.forderung_id = NEW.forderung_id AND ausbuchung_stand(a.id) <> 'abgelehnt') THEN
                    RAISE EXCEPTION 'Die Forderung % ist schon ausgebucht oder wartet auf die Freigabe.', NEW.forderung_id USING ERRCODE = 'unique_violation';
                END IF;
                SELECT f.betrag - coalesce((SELECT sum(g.betrag) FROM gutschrift g WHERE g.forderung_id = f.id), 0)
                                - coalesce((SELECT sum(z.betrag) FROM zahlung z WHERE z.forderung_id = f.id
                                             AND NOT EXISTS (SELECT FROM zahlung_aufhebung x WHERE x.zahlung_id = z.id)), 0)
                  INTO v_offen FROM forderung f WHERE f.id = NEW.forderung_id;
                IF NEW.betrag > v_offen THEN
                    RAISE EXCEPTION 'Von der Forderung % sind nur % € offen; ausgebucht werden kann höchstens das.', NEW.forderung_id, v_offen
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER ausbuchung_pruefen
                BEFORE INSERT ON ausbuchung
                FOR EACH ROW EXECUTE FUNCTION ausbuchung_pruefen();

            CREATE FUNCTION ausbuchung_entscheidung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_a ausbuchung%ROWTYPE;
            BEGIN
                SELECT * INTO v_a FROM ausbuchung WHERE id = NEW.ausbuchung_id;
                IF v_a.ohne_zweitfreigabe OR v_a.beschluss_id IS NOT NULL THEN
                    RAISE EXCEPTION 'Die Ausbuchung % braucht keine Freigabe.', NEW.ausbuchung_id USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.entschieden_von = v_a.beantragt_von THEN
                    RAISE EXCEPTION 'Eine Ausbuchung gibt eine andere Person frei als die, die sie beantragt hat (I63).' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER ausbuchung_entscheidung_pruefen
                BEFORE INSERT ON ausbuchung_entscheidung
                FOR EACH ROW EXECUTE FUNCTION ausbuchung_entscheidung_pruefen();
        SQL);

        foreach (['ausbuchung', 'ausbuchung_entscheidung'] as $tabelle) {
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
            Rechte::anfuegen($tabelle);
        }
        Protokoll::fuehren('ausbuchung');
        Protokoll::fuehren('ausbuchung_entscheidung', 'ausbuchung_id');

        // Freigeben wie die übrigen Freigaben im Bereich Finanzen: Vorstand und Kasse (4.3)
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'ausbuchung_freigeben', 'Ausbuchung einer Forderung freigeben', 'schreiben', true,
                   'Finanzen', '4.3, 7.10', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'stellv_vorsitz', 'vorstand', 'kasse'] as $rolle) {
            DB::insert("insert into rollenrecht (rolle, recht, gueltig) values (?, 'ausbuchung_freigeben', daterange(null, null))", [$rolle]);
        }
    }
};

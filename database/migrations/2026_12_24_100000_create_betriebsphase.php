<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Betriebsphase des Vereins: „in Einrichtung“ und „aktiv“ (Fachkonzept 5.5 „Vereinsstatus“, 5.12 Regel 7, I33, E-38).
 *
 *   betriebsphase   Ereignisse der Phase, nur angefügt:
 *                     einrichtung_begonnen    setzt die Ersteinrichtung (fundus:ersteinrichtung); ab hier ruhen die
 *                                             Zweitfreigaben, und der Administrator richtet allein ein
 *                     zur_abnahme_vorgelegt   der Administrator legt den Einrichtungsstand vor (Übersicht + Prüfsumme)
 *                     abnahme_abgelehnt       der Vorstand lehnt ab, mit Begründung
 *                     abgenommen              der Vorstand nimmt genau den vorgelegten Stand ab; ab jetzt gilt der
 *                                             Normalbetrieb mit den eingestellten Freigaben, das Protokoll ist festgeschrieben
 *                     zurueckgesetzt          Daten wurden in der Einrichtung gelöscht (nur Zeitpunkt, Person, Umfang)
 *
 *   Ohne einrichtung_begonnen gilt der Verein als „aktiv“. Das ist Absicht: Bestandsinstallationen und Tests
 *   bleiben im Normalbetrieb, nur eine Neueinrichtung über fundus:ersteinrichtung beginnt „in Einrichtung“.
 *
 * Hart in der Datenbank:
 *  - Abnehmen darf nur eine andere Person als die, die vorgelegt hat (I63), und nur genau den Stand, den sie vorgelegt hat
 *    (gleiche Prüfsumme), solange danach nichts zurückgesetzt wurde. Die Abnahme braucht eine Grundlage (z. B. Vorstandsbeschluss).
 *  - Nach der Abnahme gibt es kein Zurück in die Einrichtung.
 *  - Zurücksetzen löscht Daten samt Änderungsprotokoll. Das kann nur die Funktion einrichtung_zuruecksetzen() und nur,
 *    solange der Verein in Einrichtung ist (18.11.2026: das Protokoll ist bis zur Abnahme nicht festgeschrieben).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE betriebsphase (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art         text        NOT NULL CHECK (art IN ('einrichtung_begonnen', 'zur_abnahme_vorgelegt',
                                                                'abnahme_abgelehnt', 'abgenommen', 'zurueckgesetzt')),
                zeitpunkt   timestamptz NOT NULL DEFAULT now(),
                durch       bigint      REFERENCES users (id),
                vorlage_id  bigint      REFERENCES betriebsphase (id),
                grundlage   text,
                umfang      text        CHECK (umfang IN ('mitgliederdaten', 'alles')),
                stand       jsonb,
                stand_hash  text,
                CONSTRAINT betriebsphase_vorlage CHECK (
                    art NOT IN ('zur_abnahme_vorgelegt', 'abgenommen')
                    OR (stand_hash IS NOT NULL AND durch IS NOT NULL AND (art = 'abgenommen' OR stand IS NOT NULL))),
                CONSTRAINT betriebsphase_entscheidung CHECK (
                    art NOT IN ('abgenommen', 'abnahme_abgelehnt')
                    OR (vorlage_id IS NOT NULL AND durch IS NOT NULL AND btrim(coalesce(grundlage, '')) <> '')),
                CONSTRAINT betriebsphase_zuruecksetzen CHECK ((art = 'zurueckgesetzt') = (umfang IS NOT NULL))
            )
        SQL);

        DB::unprepared(<<<'SQL'
            -- 'in_einrichtung' oder 'aktiv'
            CREATE FUNCTION betriebsphase() RETURNS text
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT CASE WHEN EXISTS (SELECT FROM betriebsphase WHERE art = 'einrichtung_begonnen')
                             AND NOT EXISTS (SELECT FROM betriebsphase WHERE art = 'abgenommen')
                            THEN 'in_einrichtung' ELSE 'aktiv' END
            $$;

            CREATE FUNCTION betriebsphase_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v betriebsphase;
                letzte_vorlage bigint;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtextextended('fundus:betriebsphase', 0));

                IF NEW.art = 'einrichtung_begonnen' THEN
                    IF EXISTS (SELECT FROM betriebsphase) THEN
                        RAISE EXCEPTION 'Die Einrichtung ist schon begonnen oder abgeschlossen.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                IF betriebsphase() <> 'in_einrichtung' THEN
                    RAISE EXCEPTION 'Der Verein ist nicht in Einrichtung.' USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.art IN ('abgenommen', 'abnahme_abgelehnt') THEN
                    SELECT * INTO v FROM betriebsphase WHERE id = NEW.vorlage_id AND art = 'zur_abnahme_vorgelegt';
                    IF NOT FOUND THEN
                        RAISE EXCEPTION 'Es gibt keine Vorlage zur Abnahme.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.durch = v.durch THEN
                        RAISE EXCEPTION 'Abnehmen oder ablehnen muss eine andere Person als die, die vorgelegt hat (I63).' USING ERRCODE = 'check_violation';
                    END IF;
                    IF EXISTS (SELECT FROM betriebsphase WHERE id > v.id AND (art IN ('abgenommen', 'abnahme_abgelehnt', 'zurueckgesetzt', 'zur_abnahme_vorgelegt'))) THEN
                        RAISE EXCEPTION 'Die Vorlage ist nicht mehr aktuell; bitte neu vorlegen.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.art = 'abgenommen' AND NEW.stand_hash IS DISTINCT FROM v.stand_hash THEN
                        RAISE EXCEPTION 'Der Stand hat sich seit der Vorlage geändert; bitte neu vorlegen.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$
        SQL);
        DB::statement('CREATE TRIGGER regeln BEFORE INSERT ON betriebsphase FOR EACH ROW EXECUTE FUNCTION betriebsphase_pruefen()');
        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON betriebsphase FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        Protokoll::fuehren('betriebsphase');
        Rechte::anfuegen('betriebsphase');
        DB::statement('GRANT EXECUTE ON FUNCTION betriebsphase() TO '.Rechte::ANWENDUNG);

        $this->zuruecksetzen();
        $this->recht();
    }

    /**
     * Zurücksetzen in der Einrichtung. Läuft als Eigentümer der Tabellen (SECURITY DEFINER), weil die Anwendung
     * weder TRUNCATE noch DDL darf (E-06) und das Protokoll sonst nicht anzufassen wäre. Die Prüfung der Phase
     * liegt in der Funktion, nicht in PHP: Nach der Abnahme tut sie nichts mehr, wer sie auch aufruft.
     *
     *   einrichtung_reset_tabellen(umfang, wurzeln, behalten)
     *       „mitgliederdaten“: die Wurzeltabellen und alles, was über Fremdschlüssel daran hängt
     *       „alles“:           jede Tabelle des Schemas außer den behaltenen (Plattformkataloge, Konten, Rollen, Betriebsphase)
     *       Die Liste kommt aus der Anwendung (App\Einrichtung\Zuruecksetzen); die Funktion dient auch der Vorschau.
     *   einrichtung_zuruecksetzen(umfang, wurzeln, behalten, durch)
     *       leert diese Tabellen samt Änderungsprotokoll und vermerkt nur Zeitpunkt, Person und Umfang.
     */
    private function zuruecksetzen(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION einrichtung_reset_tabellen(p_umfang text, p_wurzeln text[], p_behalten text[]) RETURNS SETOF text
            LANGUAGE plpgsql STABLE
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF p_umfang = 'alles' THEN
                    RETURN QUERY SELECT c.relname::text FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                                  WHERE n.nspname = 'fundus' AND c.relkind IN ('r', 'p') AND c.relname <> ALL (p_behalten)
                                  ORDER BY c.relname;
                ELSIF p_umfang = 'mitgliederdaten' THEN
                    RETURN QUERY
                        WITH RECURSIVE abhaengig(oid) AS (
                            SELECT w::regclass::oid FROM unnest(p_wurzeln) AS w
                            UNION
                            SELECT f.conrelid FROM pg_constraint f JOIN abhaengig a ON f.confrelid = a.oid WHERE f.contype = 'f'
                        )
                        SELECT c.relname::text FROM abhaengig a JOIN pg_class c ON c.oid = a.oid ORDER BY c.relname;
                ELSE
                    RAISE EXCEPTION 'Unbekannter Umfang %.', p_umfang USING ERRCODE = 'check_violation';
                END IF;
            END
            $$;

            CREATE FUNCTION einrichtung_zuruecksetzen(p_umfang text, p_wurzeln text[], p_behalten text[], p_durch bigint) RETURNS void
            LANGUAGE plpgsql SECURITY DEFINER
            SET search_path = fundus, public
            AS $$
            DECLARE
                t text;
                liste text;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtextextended('fundus:betriebsphase', 0));
                IF betriebsphase() <> 'in_einrichtung' THEN
                    RAISE EXCEPTION 'Zurücksetzen geht nur, solange der Verein in Einrichtung ist.' USING ERRCODE = 'check_violation';
                END IF;

                -- Das Änderungsprotokoll gilt bis zur Abnahme nicht als festgeschrieben und geht in beiden Fällen mit
                SELECT string_agg(format('%I', x), ', ') INTO liste FROM (
                    SELECT x FROM einrichtung_reset_tabellen(p_umfang, p_wurzeln, p_behalten) AS x
                    UNION SELECT 'aenderungsprotokoll') AS alle;

                -- Die Sperren gegen TRUNCATE und die Unveränderlichkeit des Protokolls gelten bis zur Abnahme nicht
                FOR t IN SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                          WHERE n.nspname = 'fundus' AND c.relkind = 'r' LOOP
                    EXECUTE format('ALTER TABLE %I DISABLE TRIGGER USER', t);
                END LOOP;

                EXECUTE 'TRUNCATE ' || liste || ' RESTART IDENTITY';
                -- Die Mandatsreferenzen zählen mit einer eigenen Sequenz, die an keiner Spalte hängt
                IF EXISTS (SELECT FROM einrichtung_reset_tabellen(p_umfang, p_wurzeln, p_behalten) AS x WHERE x = 'sepa_mandat') THEN
                    ALTER SEQUENCE mandatsreferenz_seq RESTART;
                END IF;

                FOR t IN SELECT c.relname FROM pg_class c JOIN pg_namespace n ON n.oid = c.relnamespace
                          WHERE n.nspname = 'fundus' AND c.relkind = 'r' LOOP
                    EXECUTE format('ALTER TABLE %I ENABLE TRIGGER USER', t);
                END LOOP;

                INSERT INTO betriebsphase (art, durch, umfang) VALUES ('zurueckgesetzt', p_durch, p_umfang);
            END
            $$
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION einrichtung_reset_tabellen(text, text[], text[]) TO '.Rechte::ANWENDUNG);
        DB::statement('GRANT EXECUTE ON FUNCTION einrichtung_zuruecksetzen(text, text[], text[], bigint) TO '.Rechte::ANWENDUNG);
    }

    /** Recht „Einrichtung abnehmen“: Vorgabe Vorsitz und Stellvertretung (Fachkonzept 4.3). */
    private function recht(): void
    {
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'einrichtung_abnehmen', 'Einrichtung des Vereins abnehmen', 'schreiben', false,
                   'Verwaltung', '5.12, 21.2, E-38', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'stellv_vorsitz'] as $rolle) {
            DB::insert("insert into rollenrecht (rolle, recht, gueltig) values (?, 'einrichtung_abnehmen', daterange(null, null))", [$rolle]);
        }
    }
};

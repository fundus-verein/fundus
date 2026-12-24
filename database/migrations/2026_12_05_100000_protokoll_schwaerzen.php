<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Schwärzen im Änderungsprotokoll (Fachkonzept 17.4 Nr. 3 und 4; E-35, 18.11.2026).
 *
 * Nach Ablauf der Aufbewahrungsfrist wird eine Person „über alle Zeitstände und im Änderungsprotokoll
 * hinweg“ gelöscht. Das Protokoll ist sonst unveränderlich; geschwärzt werden darf nur so:
 *
 *   - Inhalt weg: `alt` und `neu` werden zu {"geschwaerzt": true} (wo vorher etwas stand), `kommentar`
 *     und `bezug` leer. Alles andere bleibt: lfd_nr, Tabelle, Datensatz, Aktion, wer, wann, Änderungsart,
 *     Vorgang und vor allem `vorher_hash` und `hash`. Dass es die Änderung gab, bleibt also sichtbar.
 *   - Nur mit Nachweis: Jede Schwärzung steht vorher als Zeile in `protokoll_schwaerzung` (Partner, Grund,
 *     Liste der Einträge). Diese Zeile kommt selbst ins Protokoll und hängt damit an der Kette; sie enthält
 *     keine gelöschten Inhalte (17.4 Nr. 4).
 *   - Die Prüfung der Kette (protokoll_pruefen) akzeptiert einen Eintrag, dessen Inhalt nicht mehr zum
 *     Hash passt, nur dann, wenn er genau die geschwärzte Form hat und eine Schwärzung ihn nennt.
 *     Der gespeicherte Hash des Eintrags ist dabei sein Prüfwert: Die Kette bleibt geschlossen, und wer eine
 *     alte Sicherung besitzt, kann weiterhin zeigen, dass ihr Inhalt zu genau diesem Hash gehörte.
 *
 * Geschwärzt wird nur über die Funktion protokoll_schwaerzen() (SECURITY DEFINER); die Anwendung hat am
 * Protokoll weiterhin nur Leserechte. Ein UPDATE in anderer Form, jedes DELETE und TRUNCATE bleiben verboten.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE protokoll_schwaerzung (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id  bigint      NOT NULL REFERENCES partner (id),
                grund       text        NOT NULL CHECK (btrim(grund) <> ''),
                lfd_nrn     bigint[]    NOT NULL CHECK (cardinality(lfd_nrn) > 0),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        Protokoll::fuehren('protokoll_schwaerzung');
        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON protokoll_schwaerzung
                       FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        Rechte::lesen('protokoll_schwaerzung');

        // Ersetzt am Protokoll den allgemeinen Trigger „unveraenderlich“ durch einen, der genau die
        // geschwärzte Form zulässt. Die Funktion unveraenderlich() selbst bleibt für die anderen Tabellen.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION protokoll_nur_schwaerzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                marke constant jsonb := '{"geschwaerzt": true}';
            BEGIN
                IF TG_OP = 'UPDATE'
                   AND OLD.tabelle <> 'protokoll_schwaerzung'
                   AND (NEW.lfd_nr, NEW.tabelle, NEW.datensatz, NEW.aktion, NEW.benutzer_id, NEW.aenderungsart, NEW.quelle,
                        NEW.vorgang, NEW.zeitpunkt, NEW.transaktion, NEW.vorher_hash, NEW.hash)
                       IS NOT DISTINCT FROM
                       (OLD.lfd_nr, OLD.tabelle, OLD.datensatz, OLD.aktion, OLD.benutzer_id, OLD.aenderungsart, OLD.quelle,
                        OLD.vorgang, OLD.zeitpunkt, OLD.transaktion, OLD.vorher_hash, OLD.hash)
                   -- Klammern um CASE: sonst hielte PL/pgSQL das innere THEN für das Ende der IF-Bedingung
                   AND NEW.alt IS NOT DISTINCT FROM (CASE WHEN OLD.alt IS NULL THEN NULL ELSE marke END)
                   AND NEW.neu IS NOT DISTINCT FROM (CASE WHEN OLD.neu IS NULL THEN NULL ELSE marke END)
                   AND NEW.kommentar IS NULL AND NEW.bezug IS NULL
                   AND EXISTS (SELECT 1 FROM protokoll_schwaerzung s WHERE OLD.lfd_nr = ANY (s.lfd_nrn))
                THEN
                    RETURN NEW;
                END IF;
                RAISE EXCEPTION '% auf % ist nicht erlaubt (unveränderlich; nur Schwärzen über protokoll_schwaerzen())',
                    TG_OP, TG_TABLE_NAME;
            END
            $$;

            DROP TRIGGER unveraenderlich ON aenderungsprotokoll;
            CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON aenderungsprotokoll
                FOR EACH ROW EXECUTE FUNCTION protokoll_nur_schwaerzen();
        SQL);

        // Schwärzt die genannten Einträge und hält das vorher in protokoll_schwaerzung fest. Läuft mit den
        // Rechten des Eigentümers, weil die Anwendung das Protokoll nicht ändern darf.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION protokoll_schwaerzen(p_partner_id bigint, p_grund text, p_lfd_nrn bigint[]) RETURNS integer
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = fundus, public
            AS $$
            DECLARE
                anzahl integer;
                nrn    bigint[] := ARRAY(SELECT DISTINCT unnest(p_lfd_nrn) ORDER BY 1);
            BEGIN
                IF EXISTS (SELECT 1 FROM unnest(nrn) n WHERE NOT EXISTS (SELECT 1 FROM aenderungsprotokoll WHERE lfd_nr = n)) THEN
                    RAISE EXCEPTION 'Nicht jeder genannte Protokolleintrag existiert.' USING ERRCODE = 'check_violation';
                END IF;
                INSERT INTO protokoll_schwaerzung (partner_id, grund, lfd_nrn) VALUES (p_partner_id, p_grund, nrn);
                UPDATE aenderungsprotokoll
                   SET alt = CASE WHEN alt IS NULL THEN NULL ELSE '{"geschwaerzt": true}'::jsonb END,
                       neu = CASE WHEN neu IS NULL THEN NULL ELSE '{"geschwaerzt": true}'::jsonb END,
                       kommentar = NULL, bezug = NULL
                 WHERE lfd_nr = ANY (nrn);
                GET DIAGNOSTICS anzahl = ROW_COUNT;
                RETURN anzahl;
            END
            $$;
            REVOKE ALL ON FUNCTION protokoll_schwaerzen(bigint, text, bigint[]) FROM PUBLIC;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION protokoll_schwaerzen(bigint, text, bigint[]) TO '.Rechte::ANWENDUNG);

        // Prüfung der Kette wie bisher; ein geschwärzter Eintrag gilt als in Ordnung, wenn er genau die
        // geschwärzte Form hat und eine Schwärzung ihn nennt. Kette und Lückenlosigkeit prüft sie immer.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION protokoll_pruefen()
              RETURNS TABLE (erste_abweichung bigint, eintraege bigint, letzter_hash text)
            LANGUAGE sql STABLE SET search_path = fundus, public
            AS $$
              WITH geschwaerzt AS (
                SELECT DISTINCT unnest(lfd_nrn) AS lfd_nr FROM protokoll_schwaerzung
              ), kette AS (
                SELECT p.lfd_nr, p.hash,
                       p.hash = protokoll_hash(p)
                         OR (p.lfd_nr IN (SELECT lfd_nr FROM geschwaerzt)
                             AND p.tabelle <> 'protokoll_schwaerzung'
                             AND coalesce(p.alt, p.neu) IS NOT NULL
                             AND (p.alt IS NULL OR p.alt = '{"geschwaerzt": true}'::jsonb)
                             AND (p.neu IS NULL OR p.neu = '{"geschwaerzt": true}'::jsonb)
                             AND p.kommentar IS NULL AND p.bezug IS NULL)          AS inhalt_ok,
                       p.vorher_hash = coalesce(lag(p.hash) OVER w, '\x00'::bytea) AS kette_ok,
                       p.lfd_nr = row_number() OVER w                           AS lueckenlos
                  FROM aenderungsprotokoll p
                WINDOW w AS (ORDER BY p.lfd_nr))
              SELECT (SELECT min(lfd_nr) FROM kette WHERE NOT (inhalt_ok AND kette_ok AND lueckenlos)),
                     (SELECT count(*) FROM kette),
                     (SELECT encode(hash, 'hex') FROM kette ORDER BY lfd_nr DESC LIMIT 1)
            $$
        SQL);
    }
};

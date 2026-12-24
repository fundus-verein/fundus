<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Mehrere Klassen je Dokument (Fachkonzept 11.7; 18.12.2026, Entscheidung „Mehrere Klassen je Dokument“: „Frist und
 * Rechte richten sich nach der strengsten Klasse“).
 *
 *   dokument.dokumentklasse  bleibt die Hauptklasse. Sie steuert wie bisher, was mit dem Dokument geschieht (Beleg,
 *                            Kündigung, Stapel, KI-Vorschlag, Sperre dokument_klasse_fest).
 *   dokument_klasse          weitere Klassen des Dokuments, beliebig viele, löschen und neu setzen statt ändern. Nur an
 *                            einem eingeordneten Dokument, nie die Hauptklasse ein zweites Mal.
 *   dokumentklasse.nur_ordnung
 *                            Klasse ohne eigenes Recht und ohne eigene Frist, z. B. „Sommerfest 2026“: ein reines
 *                            Ordnungsmerkmal (Tag). Sie ändert nie, wer ein Dokument sieht und wie lange es bleibt, und
 *                            taugt darum nie als Hauptklasse.
 *
 * Strengste Klasse gilt:
 *   - Frist: dokument_loeschbar_ab nimmt die späteste aller fachlichen Klassen; dauerhaft, wenn eine dauerhaft ist.
 *   - Sehen: nur wer das Recht jeder fachlichen Klasse hat (App\Dokumente\Sichtbarkeit).
 *   - Externe Ablage: ausgeschlossen, wenn eine Klasse ausgeschlossen ist (App\Ablage\Dokumentspiegel).
 *   - Löschen: dokument_loeschen löscht die weiteren Klassen mit und schwärzt ihre Protokolleinträge.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->ordnungsklassen();
        $this->weitereKlassen();
        $this->fristUndLoeschen();
    }

    private function ordnungsklassen(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE dokumentklasse
                ALTER COLUMN recht_sehen DROP NOT NULL,
                ALTER COLUMN aufbewahrungsklasse DROP NOT NULL,
                ADD COLUMN nur_ordnung boolean NOT NULL DEFAULT false,
                ADD CONSTRAINT dokumentklasse_ordnung_ohne_recht_und_frist
                    CHECK (nur_ordnung = (recht_sehen IS NULL) AND nur_ordnung = (aufbewahrungsklasse IS NULL)),
                ADD CONSTRAINT dokumentklasse_ordnung_nicht_fest CHECK (NOT (nur_ordnung AND fest)),
                ADD CONSTRAINT dokumentklasse_ordnung_nicht_ausgeschlossen CHECK (NOT (nur_ordnung AND extern_ausgeschlossen));
            COMMENT ON COLUMN dokumentklasse.nur_ordnung IS 'Ordnungsmerkmal ohne Recht und Frist (Tag); nie Hauptklasse eines Dokuments';

            -- Aus einer fachlichen Klasse wird nie eine Ordnungsklasse und umgekehrt: Dokumente hängen schon daran
            CREATE FUNCTION dokumentklasse_ordnung_bleibt() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.nur_ordnung IS DISTINCT FROM OLD.nur_ordnung THEN
                    RAISE EXCEPTION 'Ob eine Klasse nur der Ordnung dient, steht beim Anlegen fest.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER dokumentklasse_ordnung_bleibt BEFORE UPDATE OF nur_ordnung ON dokumentklasse
                FOR EACH ROW EXECUTE FUNCTION dokumentklasse_ordnung_bleibt();

            -- Die Hauptklasse ist immer eine fachliche Klasse: Sie trägt Recht und Frist
            CREATE FUNCTION dokument_hauptklasse_fachlich() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.dokumentklasse IS NOT NULL
                   AND EXISTS (SELECT 1 FROM dokumentklasse WHERE schluessel = NEW.dokumentklasse AND nur_ordnung) THEN
                    RAISE EXCEPTION 'Eine Ordnungsklasse kann nicht die Hauptklasse eines Dokuments sein.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.dokumentklasse IS NOT NULL
                   AND EXISTS (SELECT 1 FROM dokument_klasse WHERE dokument_id = NEW.id AND dokumentklasse = NEW.dokumentklasse) THEN
                    RAISE EXCEPTION 'Diese Klasse steht schon unter den weiteren Klassen des Dokuments.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }

    private function weitereKlassen(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE TABLE dokument_klasse (
                dokument_id    bigint NOT NULL REFERENCES dokument (id),
                dokumentklasse text   NOT NULL REFERENCES dokumentklasse (schluessel),
                PRIMARY KEY (dokument_id, dokumentklasse)
            );
            COMMENT ON TABLE dokument_klasse IS 'Post & Dokumente: weitere Klassen eines Dokuments neben der Hauptklasse; die strengste Klasse gilt';

            CREATE TRIGGER dokument_hauptklasse_fachlich BEFORE INSERT OR UPDATE OF dokumentklasse ON dokument
                FOR EACH ROW EXECUTE FUNCTION dokument_hauptklasse_fachlich();

            -- Weitere Klassen nur an einem eingeordneten Dokument und nie die Hauptklasse doppelt
            CREATE FUNCTION dokument_klasse_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                haupt text;
            BEGIN
                SELECT dokumentklasse INTO haupt FROM dokument WHERE id = NEW.dokument_id;
                IF haupt IS NULL THEN
                    RAISE EXCEPTION 'Weitere Klassen bekommt ein Dokument erst, wenn es eingeordnet ist.' USING ERRCODE = 'check_violation';
                END IF;
                IF haupt = NEW.dokumentklasse THEN
                    RAISE EXCEPTION 'Das ist schon die Hauptklasse des Dokuments.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER dokument_klasse_pruefen BEFORE INSERT OR UPDATE ON dokument_klasse
                FOR EACH ROW EXECUTE FUNCTION dokument_klasse_pruefen();
        SQL);

        // Schlüssel im Protokoll ist das Dokument: „Welche Klassen hatte Dokument 12 wann?“
        Protokoll::fuehren('dokument_klasse', 'dokument_id');
        Rechte::verknuepfen('dokument_klasse');
    }

    private function fristUndLoeschen(): void
    {
        DB::unprepared(<<<'SQL'
            -- Die späteste Frist aller fachlichen Klassen; dauerhaft, sobald eine dauerhaft ist. Ohne Klasse: Posteingang.
            CREATE OR REPLACE FUNCTION dokument_loeschbar_ab(p_dokument_id bigint) RETURNS date
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
              SELECT CASE WHEN bool_or(k.frist_monate IS NULL) THEN NULL
                          ELSE max(CASE WHEN k.beginn = 'Ende des Kalenderjahres'
                                        THEN (make_date(extract(year FROM d.eingangsdatum)::int + 1, 1, 1) + make_interval(months => k.frist_monate))::date
                                        ELSE (d.eingangsdatum + make_interval(months => k.frist_monate))::date END) END
                FROM dokument d
                CROSS JOIN LATERAL (SELECT d.dokumentklasse AS schluessel
                                    UNION SELECT x.dokumentklasse FROM dokument_klasse x WHERE x.dokument_id = d.id) alle
                LEFT JOIN dokumentklasse a ON a.schluessel = alle.schluessel
                JOIN aufbewahrungsklasse k ON k.schluessel = coalesce(a.aufbewahrungsklasse, 'posteingang')
               WHERE d.id = p_dokument_id AND NOT coalesce(a.nur_ordnung, false)
            $$;

            CREATE OR REPLACE FUNCTION dokument_loeschen(p_dokument_id bigint, p_grund text) RETURNS integer
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = fundus, public
            AS $$
            DECLARE
                d     dokument;
                ab    date := dokument_loeschbar_ab(p_dokument_id);
                vers  integer;
                nrn   bigint[];
            BEGIN
                SELECT * INTO d FROM dokument WHERE id = p_dokument_id FOR UPDATE;
                IF NOT FOUND THEN
                    RAISE EXCEPTION 'Dokument % gibt es nicht.', p_dokument_id USING ERRCODE = 'check_violation';
                END IF;
                IF ab IS NULL OR ab > current_date THEN
                    RAISE EXCEPTION 'Die Aufbewahrungsfrist von Dokument % läuft noch%.', p_dokument_id,
                        CASE WHEN ab IS NULL THEN ' (dauerhaft)' ELSE ' (bis ' || to_char(ab - 1, 'DD.MM.YYYY') || ')' END
                        USING ERRCODE = 'check_violation';
                END IF;

                SELECT count(*) INTO vers FROM dokument_version WHERE dokument_id = p_dokument_id;
                INSERT INTO dokument_loeschung (dokument_id, dokumentklasse, eingangsdatum, versionen, grund)
                     VALUES (p_dokument_id, d.dokumentklasse, d.eingangsdatum, vers, p_grund);

                -- Ab hier entstehende Protokolleinträge (die DELETEs) enthalten die alten Werte und werden mitgeschwärzt
                DELETE FROM dokument_klasse WHERE dokument_id = p_dokument_id;
                DELETE FROM dokument_bezug WHERE dokument_id = p_dokument_id;
                DELETE FROM dokument_version WHERE dokument_id = p_dokument_id;
                DELETE FROM dokument WHERE id = p_dokument_id;

                nrn := ARRAY(
                    SELECT lfd_nr FROM aenderungsprotokoll
                     WHERE (tabelle = 'dokument' AND datensatz = p_dokument_id::text)
                        OR (tabelle IN ('dokument_version', 'dokument_bezug', 'dokument_klasse', 'dokumentversion', 'dokumentbezug')
                            AND p_dokument_id::text IN (alt ->> 'dokument_id', neu ->> 'dokument_id')));
                PERFORM protokoll_schwaerzen_kern('dokument', NULL, p_dokument_id, p_grund, nrn);
                RETURN vers;
            END
            $$;
            REVOKE ALL ON FUNCTION dokument_loeschen(bigint, text) FROM PUBLIC;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION dokument_loeschen(bigint, text) TO '.Rechte::ANWENDUNG);
    }
};

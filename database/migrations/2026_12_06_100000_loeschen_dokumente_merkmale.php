<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Löschen nach Aufbewahrungsfrist, Teil 2 (Fachkonzept 17.4, 11.7; E-35): Dokumente und beendete Werte
 * freier Merkmale.
 *
 *   protokoll_schwaerzung      betrifft jetzt genau eins: einen Partner oder ein (gelöschtes) Dokument; dazu
 *                              der Anlass (Anonymisierung der Person, abgelaufene Merkmalswerte, Dokument), damit
 *                              die Löschliste nur wirklich anonymisierte Personen ausblendet
 *   dokument_loeschung         Nachweis je gelöschtem Dokument: Art, Eingang, Zahl der Versionen, Grund.
 *                              Ohne Titel und Dateinamen, die könnten Namen enthalten (17.4 Nr. 4)
 *   dokument_loeschen()        einziger Weg, ein Dokument zu löschen (SECURITY DEFINER). Prüft die Frist in der
 *                              Datenbank, weil sie eine gesetzliche Untergrenze ist (§ 147 AO, I32), löscht
 *                              Bezüge, Versionen und Dokument und schwärzt deren Protokolleinträge
 *   dokumentversion_schuetzen  erlaubt DELETE nur noch für ein Dokument mit Löschnachweis
 *
 * Dokumente, auf die noch etwas verweist (Beleg, Kontoauszug, SEPA-Mandat, Inventar), lassen sich nicht
 * löschen; das verhindern schon die Fremdschlüssel. Die Dateien entfernt die Anwendung nach dem Löschen,
 * soweit keine andere Version denselben Inhalt hat (Ablage nach SHA-256).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE protokoll_schwaerzung
                ALTER COLUMN partner_id DROP NOT NULL,
                ADD COLUMN dokument_id bigint,
                ADD COLUMN anlass text NOT NULL DEFAULT 'anonymisierung' CHECK (anlass IN ('anonymisierung', 'merkmalswerte', 'dokument')),
                ADD CONSTRAINT protokoll_schwaerzung_betrifft CHECK (num_nonnulls(partner_id, dokument_id) = 1),
                ADD CONSTRAINT protokoll_schwaerzung_anlass CHECK ((anlass = 'dokument') = (dokument_id IS NOT NULL))
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE dokument_loeschung (
                dokument_id   bigint      PRIMARY KEY,
                dokumentart   text        REFERENCES dokumentart (schluessel),
                eingangsdatum date        NOT NULL,
                versionen     integer     NOT NULL CHECK (versionen >= 0),
                grund         text        NOT NULL CHECK (btrim(grund) <> ''),
                geloescht_am  timestamptz NOT NULL DEFAULT now()
            )
        SQL);
        Protokoll::fuehren('dokument_loeschung', 'dokument_id');
        DB::statement('CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON dokument_loeschung
                       FOR EACH ROW EXECUTE FUNCTION unveraenderlich()');
        Rechte::lesen('dokument_loeschung');

        // Gemeinsamer Kern des Schwärzens; die öffentlichen Funktionen legen nur fest, wen es betrifft
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION protokoll_schwaerzen_kern(p_anlass text, p_partner_id bigint, p_dokument_id bigint, p_grund text, p_lfd_nrn bigint[]) RETURNS integer
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                anzahl integer;
                nrn    bigint[] := ARRAY(SELECT DISTINCT unnest(p_lfd_nrn) ORDER BY 1);
            BEGIN
                IF cardinality(nrn) = 0 THEN
                    RETURN 0;
                END IF;
                IF EXISTS (SELECT 1 FROM unnest(nrn) n WHERE NOT EXISTS (SELECT 1 FROM aenderungsprotokoll WHERE lfd_nr = n)) THEN
                    RAISE EXCEPTION 'Nicht jeder genannte Protokolleintrag existiert.' USING ERRCODE = 'check_violation';
                END IF;
                INSERT INTO protokoll_schwaerzung (anlass, partner_id, dokument_id, grund, lfd_nrn) VALUES (p_anlass, p_partner_id, p_dokument_id, p_grund, nrn);
                UPDATE aenderungsprotokoll
                   SET alt = CASE WHEN alt IS NULL THEN NULL ELSE '{"geschwaerzt": true}'::jsonb END,
                       neu = CASE WHEN neu IS NULL THEN NULL ELSE '{"geschwaerzt": true}'::jsonb END,
                       kommentar = NULL, bezug = NULL
                 WHERE lfd_nr = ANY (nrn);
                GET DIAGNOSTICS anzahl = ROW_COUNT;
                RETURN anzahl;
            END
            $$;
            REVOKE ALL ON FUNCTION protokoll_schwaerzen_kern(text, bigint, bigint, text, bigint[]) FROM PUBLIC;

            CREATE OR REPLACE FUNCTION protokoll_schwaerzen(p_partner_id bigint, p_grund text, p_lfd_nrn bigint[]) RETURNS integer
            LANGUAGE sql
            SECURITY DEFINER
            SET search_path = fundus, public
            AS $$ SELECT protokoll_schwaerzen_kern('anonymisierung', p_partner_id, NULL, p_grund, p_lfd_nrn) $$;

            -- Abgelaufene Werte freier Merkmale einer Person, die selbst noch nicht gelöscht wird
            CREATE FUNCTION protokoll_schwaerzen_merkmale(p_partner_id bigint, p_grund text, p_lfd_nrn bigint[]) RETURNS integer
            LANGUAGE sql
            SECURITY DEFINER
            SET search_path = fundus, public
            AS $$ SELECT protokoll_schwaerzen_kern('merkmalswerte', p_partner_id, NULL, p_grund, p_lfd_nrn) $$;
            REVOKE ALL ON FUNCTION protokoll_schwaerzen_merkmale(bigint, text, bigint[]) FROM PUBLIC;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION protokoll_schwaerzen_merkmale(bigint, text, bigint[]) TO '.Rechte::ANWENDUNG);

        // Frühester Löschtag eines Dokuments nach seiner Aufbewahrungsklasse; NULL = dauerhaft. Ein Dokument
        // ohne Art (Status „neu“) ist ein nicht zugeordneter Eingang (Klasse „posteingang“).
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION dokument_loeschbar_ab(p_dokument_id bigint) RETURNS date
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
              SELECT CASE WHEN k.frist_monate IS NULL THEN NULL
                          WHEN k.beginn = 'Ende des Kalenderjahres'
                          THEN (make_date(extract(year FROM d.eingangsdatum)::int + 1, 1, 1) + make_interval(months => k.frist_monate))::date
                          ELSE (d.eingangsdatum + make_interval(months => k.frist_monate))::date END
                FROM dokument d
                LEFT JOIN dokumentart a ON a.schluessel = d.dokumentart
                JOIN aufbewahrungsklasse k ON k.schluessel = coalesce(a.aufbewahrungsklasse, 'posteingang')
               WHERE d.id = p_dokument_id
            $$;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION dokument_loeschbar_ab(bigint) TO '.Rechte::ANWENDUNG);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION dokument_loeschen(p_dokument_id bigint, p_grund text) RETURNS integer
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

                SELECT count(*) INTO vers FROM dokumentversion WHERE dokument_id = p_dokument_id;
                INSERT INTO dokument_loeschung (dokument_id, dokumentart, eingangsdatum, versionen, grund)
                     VALUES (p_dokument_id, d.dokumentart, d.eingangsdatum, vers, p_grund);

                -- Ab hier entstehende Protokolleinträge (die DELETEs) enthalten die alten Werte und werden mitgeschwärzt
                DELETE FROM dokumentbezug WHERE dokument_id = p_dokument_id;
                DELETE FROM dokumentversion WHERE dokument_id = p_dokument_id;
                DELETE FROM dokument WHERE id = p_dokument_id;

                nrn := ARRAY(
                    SELECT lfd_nr FROM aenderungsprotokoll
                     WHERE (tabelle = 'dokument' AND datensatz = p_dokument_id::text)
                        OR (tabelle IN ('dokumentversion', 'dokumentbezug')
                            AND p_dokument_id::text IN (alt ->> 'dokument_id', neu ->> 'dokument_id')));
                PERFORM protokoll_schwaerzen_kern('dokument', NULL, p_dokument_id, p_grund, nrn);
                RETURN vers;
            END
            $$;
            REVOKE ALL ON FUNCTION dokument_loeschen(bigint, text) FROM PUBLIC;
        SQL);
        DB::statement('GRANT EXECUTE ON FUNCTION dokument_loeschen(bigint, text) TO '.Rechte::ANWENDUNG);

        // Versionen bleiben unveränderlich; löschen nur, wenn das Dokument einen Löschnachweis hat
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION dokumentversion_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF EXISTS (SELECT 1 FROM dokument_loeschung WHERE dokument_id = OLD.dokument_id) THEN
                        RETURN OLD;
                    END IF;
                    RAISE EXCEPTION 'Dokumentversionen werden nicht gelöscht; eine neue Fassung ist eine neue Version (G5).'
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    -- lückenlos hochzählen, damit "Version 3" immer zwei Vorgänger hat
                    IF NEW.nummer <> coalesce((SELECT max(nummer) FROM dokumentversion WHERE dokument_id = NEW.dokument_id), 0) + 1 THEN
                        RAISE EXCEPTION 'Die nächste Version von Dokument % hat eine andere Nummer.', NEW.dokument_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.sichtkontrolle_von IS NOT NULL THEN
                        RAISE EXCEPTION 'Die Sichtkontrolle kommt nach dem Hochladen.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                -- UPDATE: nur die Sichtkontrolle, nur einmal
                IF (NEW.id, NEW.dokument_id, NEW.nummer, NEW.dateiname, NEW.mime, NEW.groesse, NEW.sha256,
                    NEW.grund, NEW.hochgeladen_von, NEW.hochgeladen_am)
                   IS DISTINCT FROM
                   (OLD.id, OLD.dokument_id, OLD.nummer, OLD.dateiname, OLD.mime, OLD.groesse, OLD.sha256,
                    OLD.grund, OLD.hochgeladen_von, OLD.hochgeladen_am) THEN
                    RAISE EXCEPTION 'Eine Dokumentversion ist unveränderlich (G5).'
                        USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.sichtkontrolle_von IS NOT NULL THEN
                    RAISE EXCEPTION 'Die Sichtkontrolle ist schon vermerkt.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }
};

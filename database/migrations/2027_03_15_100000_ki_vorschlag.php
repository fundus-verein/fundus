<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * KI-Vorschläge in einer Tabelle, und ihre Felder nicht mehr im Änderungsprotokoll
 * (Fachkonzept 11.9, 17.4, E-08, E-43; 24.11.2026).
 *
 * Befund: aufnahmevorschlag.felder und belegvorschlag.felder stehen seit E-43 im Klartext. Der Protokoll-Trigger
 * schrieb die ganze Zeile mit, also Name, Anschrift und IBAN aus der Beitrittserklärung oder Rechnung. Das Leeren
 * nach der Übernahme (Datenminimierung) erreichte das unveränderliche Protokoll nicht, und die Schwärzung kannte
 * diese Tabellen nicht.
 *
 *   ki_vorschlag   ersetzt aufnahmevorschlag und belegvorschlag: gleiche Spalten, dazu `art` (aufnahme, beleg).
 *                  `seiten` nur beim Beleg (Teil eines Eingangs), Ziel `partner_id` oder `beleg_id` passend zur Art.
 *                  `felder` ist jsonb und im Protokoll ausgespart (wie formulareingang.angaben): Dort steht nur
 *                  „(geschützt)“ bzw. „(geändert)“.
 *
 * Übernommen werden alle Vorschläge mit Ergebnis (Trefferquote) und alle offenen mit Klartext-Feldern. Offene
 * Vorschläge, deren Felder noch mit dem APP_KEY verschlüsselt sind (vor E-43), werden nicht übernommen: Die
 * Migration hat den Schlüssel nicht, der Hintergrund liest das Dokument neu.
 *
 * Die alten Protokolleinträge beider Tabellen werden geschwärzt (E-35): neuer Anlass „vorschlag“ in
 * protokoll_schwaerzen_kern, erlaubt nur für diese beiden Tabellen und erst, wenn es sie nicht mehr gibt. Die
 * Funktion ist sonst unverändert aus 2027_01_15_100000_notiz übernommen. Nummer, Tabelle, Aktion, wer, wann und
 * die Hashes bleiben, die Prüfkette bleibt geschlossen.
 *
 * Außerdem: umstellcode.code_hash wird im Protokoll ausgespart wie rueckfrage_zugang.zugang_hash und
 * formularentwurf.zugang_hash (eine Regel für alle Zugangs-Hashes).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE ki_vorschlag (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                -- aufnahme: Felder der Aufnahmemaske aus einer Beitrittserklärung; beleg: Belegfelder eines Teils
                art                text        NOT NULL CHECK (art IN ('aufnahme', 'beleg')),
                dokumentversion_id bigint      NOT NULL REFERENCES dokumentversion (id) ON DELETE CASCADE,
                -- nur beim Beleg: die Seiten des Teils im Eingang, in Seitenreihenfolge
                seiten             integer[]   CHECK (cardinality(seiten) > 0 AND array_position(seiten, NULL) IS NULL),
                status             text        NOT NULL CHECK (status IN ('in_arbeit', 'fertig', 'fehler')),
                -- womit gelesen wurde, z. B. „mistral-bild:mistral-medium-latest“ (11.9: Verfahren am Vorschlag)
                verfahren          text        NOT NULL CHECK (btrim(verfahren) <> ''),
                -- gelesene Felder mit Hinweisen und Sicherheit; leer bei Fehler und nach dem Ergebnis (Datenminimierung)
                felder             jsonb       CHECK (jsonb_typeof(felder) = 'object'),
                fehler             text,
                versuche           smallint    NOT NULL DEFAULT 1 CHECK (versuche BETWEEN 1 AND 10),
                naechster_versuch  timestamptz,
                dauer_ms           integer     CHECK (dauer_ms >= 0),
                ergebnis           text        CHECK (ergebnis IN ('uebernommen', 'geaendert')),
                -- Namen der Felder, die der Mensch anders gespeichert hat als vorgeschlagen (keine Werte)
                geaenderte_felder  text[],
                partner_id         bigint      REFERENCES partner (id),
                beleg_id           bigint      REFERENCES beleg (id),
                CONSTRAINT ki_vorschlag_seiten CHECK ((art = 'beleg') = (seiten IS NOT NULL)),
                CONSTRAINT ki_vorschlag_ziel CHECK ((art = 'aufnahme' AND beleg_id IS NULL) OR (art = 'beleg' AND partner_id IS NULL)),
                CONSTRAINT ki_vorschlag_ergebnis CHECK (
                    (ergebnis IS NULL AND geaenderte_felder IS NULL AND partner_id IS NULL AND beleg_id IS NULL)
                    OR (ergebnis IS NOT NULL AND geaenderte_felder IS NOT NULL AND num_nonnulls(partner_id, beleg_id) = 1
                        AND felder IS NULL AND status = 'fertig')),
                CONSTRAINT ki_vorschlag_fehler CHECK (status <> 'fehler' OR (fehler IS NOT NULL AND felder IS NULL))
            )
        SQL);
        // Je Version höchstens ein Aufnahmevorschlag, je Teil (Version + Seiten) höchstens ein Belegvorschlag
        DB::statement("CREATE UNIQUE INDEX ki_vorschlag_aufnahme_einmal ON ki_vorschlag (dokumentversion_id) WHERE art = 'aufnahme'");
        DB::statement("CREATE UNIQUE INDEX ki_vorschlag_beleg_einmal ON ki_vorschlag (dokumentversion_id, seiten) WHERE art = 'beleg'");
        // Die Suche nach fälligen Versuchen läuft jede Minute
        DB::statement("CREATE INDEX ki_vorschlag_offen_index ON ki_vorschlag (naechster_versuch) WHERE status <> 'fertig'");

        // Ein festgestelltes Ergebnis ist ein Nachweis für die Trefferquote: nicht mehr umschreiben.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION ki_vorschlag_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF OLD.ergebnis IS NOT NULL THEN
                    RAISE EXCEPTION 'Das Ergebnis dieses Vorschlags steht schon fest.' USING ERRCODE = 'check_violation';
                END IF;
                IF (NEW.art, NEW.dokumentversion_id, NEW.seiten) IS DISTINCT FROM (OLD.art, OLD.dokumentversion_id, OLD.seiten) THEN
                    RAISE EXCEPTION 'Ein Vorschlag gehört fest zu seinem Dokument und seinen Seiten.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER ki_vorschlag_schuetzen
                BEFORE UPDATE ON ki_vorschlag
                FOR EACH ROW EXECUTE FUNCTION ki_vorschlag_schuetzen();
        SQL);

        // felder nie ins Protokoll: Dort stünden die gelesenen Personendaten samt IBAN unlöschbar im Klartext
        Protokoll::fuehren('ki_vorschlag', 'id', ['felder']);
        // Löschen nur über die Dokumentversion (Kaskade); die Anwendung löscht nie selbst
        DB::statement('GRANT SELECT, INSERT, UPDATE ON TABLE ki_vorschlag TO '.Rechte::ANWENDUNG);
        DB::statement('GRANT USAGE ON SEQUENCE ki_vorschlag_id_seq TO '.Rechte::ANWENDUNG);

        $this->uebernehmen();
        $this->alteEintraegeSchwaerzen();
        $this->umstellcode();
    }

    /** Daten übernehmen (in der alten Reihenfolge), dann die beiden Tabellen auflösen */
    private function uebernehmen(): void
    {
        // Klartext-JSON beginnt mit „{“, eine Laravel-Chiffre (Base64) nie
        DB::statement(<<<'SQL'
            INSERT INTO ki_vorschlag (art, dokumentversion_id, status, verfahren, felder, fehler, versuche, naechster_versuch,
                                      dauer_ms, ergebnis, geaenderte_felder, partner_id)
            SELECT 'aufnahme', dokumentversion_id, status, verfahren, felder::jsonb, fehler, versuche, naechster_versuch,
                   dauer_ms, ergebnis, geaenderte_felder, partner_id
              FROM aufnahmevorschlag
             WHERE felder IS NULL OR ltrim(felder) LIKE '{%'
             ORDER BY id
        SQL);
        DB::statement(<<<'SQL'
            INSERT INTO ki_vorschlag (art, dokumentversion_id, seiten, status, verfahren, felder, fehler, versuche, naechster_versuch,
                                      dauer_ms, ergebnis, geaenderte_felder, beleg_id)
            SELECT 'beleg', dokumentversion_id, seiten, status, verfahren, felder::jsonb, fehler, versuche, naechster_versuch,
                   dauer_ms, ergebnis, geaenderte_felder, beleg_id
              FROM belegvorschlag
             WHERE felder IS NULL OR ltrim(felder) LIKE '{%'
             ORDER BY id
        SQL);
        DB::statement('DROP TABLE aufnahmevorschlag, belegvorschlag');
        DB::statement('DROP FUNCTION aufnahmevorschlag_schuetzen(), belegvorschlag_schuetzen()');
    }

    private function alteEintraegeSchwaerzen(): void
    {
        DB::statement('ALTER TABLE protokoll_schwaerzung DROP CONSTRAINT protokoll_schwaerzung_anlass_check');
        DB::statement("ALTER TABLE protokoll_schwaerzung ADD CONSTRAINT protokoll_schwaerzung_anlass_check
            CHECK (anlass IN ('anonymisierung', 'merkmalswerte', 'dokument', 'bankdaten', 'vorschlag'))");
        // „vorschlag“ betrifft weder eine Person noch ein Dokument, sondern zwei aufgelöste Tabellen als Ganzes
        DB::statement('ALTER TABLE protokoll_schwaerzung DROP CONSTRAINT protokoll_schwaerzung_betrifft');
        DB::statement("ALTER TABLE protokoll_schwaerzung ADD CONSTRAINT protokoll_schwaerzung_betrifft
            CHECK (num_nonnulls(partner_id, dokument_id) = CASE WHEN anlass = 'vorschlag' THEN 0 ELSE 1 END)");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protokoll_schwaerzen_kern(p_anlass text, p_partner_id bigint, p_dokument_id bigint, p_grund text, p_lfd_nrn bigint[]) RETURNS integer
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                anzahl  integer;
                nrn     bigint[] := ARRAY(SELECT DISTINCT unnest(p_lfd_nrn) ORDER BY 1);
                marke   constant jsonb := '{"geschwaerzt": true}';
                -- Abschließende Liste je Anlass. Buchführungstabellen fehlen hier mit Absicht (§ 147 AO).
                erlaubt text[] := CASE p_anlass
                    WHEN 'anonymisierung' THEN ARRAY['personenname', 'personendaten', 'organisationsname', 'einwilligung',
                                                     'kommunikationsvorgabe', 'anschrift_zustand', 'adressabgleich_ergebnis',
                                                     'email_adresse_zustand', 'telefonnummer_zustand', 'merkmalswert_zustand', 'notiz']
                    WHEN 'merkmalswerte'  THEN ARRAY['merkmalswert_zustand']
                    WHEN 'bankdaten'      THEN ARRAY['bankverbindung_zustand']
                    WHEN 'dokument'       THEN ARRAY['dokument', 'dokumentversion', 'dokumentbezug']
                    -- aufgelöste Vorschlagstabellen: ihre Einträge trugen die gelesenen Felder im Klartext (E-43)
                    WHEN 'vorschlag'      THEN ARRAY['aufnahmevorschlag', 'belegvorschlag']
                END;
                falsch  bigint;
            BEGIN
                IF erlaubt IS NULL THEN
                    RAISE EXCEPTION 'Unbekannter Anlass „%“ zum Schwärzen.', p_anlass USING ERRCODE = 'check_violation';
                END IF;
                IF cardinality(nrn) = 0 THEN
                    RETURN 0;
                END IF;
                IF EXISTS (SELECT 1 FROM unnest(nrn) n WHERE NOT EXISTS (SELECT 1 FROM aenderungsprotokoll WHERE lfd_nr = n)) THEN
                    RAISE EXCEPTION 'Nicht jeder genannte Protokolleintrag existiert.' USING ERRCODE = 'check_violation';
                END IF;

                -- 1. Nur Tabellen des Anlasses
                SELECT p.lfd_nr INTO falsch FROM aenderungsprotokoll p
                 WHERE p.lfd_nr = ANY (nrn) AND NOT (p.tabelle = ANY (erlaubt)) ORDER BY 1 LIMIT 1;
                IF FOUND THEN
                    RAISE EXCEPTION 'Protokolleintrag % darf bei „%“ nicht geschwärzt werden (Tabelle nicht vorgesehen).', falsch, p_anlass
                        USING ERRCODE = 'check_violation';
                END IF;

                IF p_anlass NOT IN ('dokument', 'vorschlag') THEN
                    -- 2. Nur Einträge dieser Person (schon geschwärzte tragen keinen Inhalt mehr und bleiben, wie sie sind)
                    SELECT p.lfd_nr INTO falsch FROM aenderungsprotokoll p
                     WHERE p.lfd_nr = ANY (nrn)
                       AND NOT (coalesce(p.alt, marke) = marke AND coalesce(p.neu, marke) = marke)
                       AND p_partner_id IS DISTINCT FROM protokoll_inhalt_partner(p.tabelle, p.alt)
                       AND p_partner_id IS DISTINCT FROM protokoll_inhalt_partner(p.tabelle, p.neu)
                     ORDER BY 1 LIMIT 1;
                    IF FOUND THEN
                        RAISE EXCEPTION 'Protokolleintrag % gehört nicht zu Partner %.', falsch, p_partner_id USING ERRCODE = 'check_violation';
                    END IF;
                END IF;

                -- 3. Die Daten sind gelöscht und dürfen es sein
                IF p_anlass = 'anonymisierung' THEN
                    IF NOT EXISTS (SELECT 1 FROM mitgliedschaft WHERE partner_id = p_partner_id)
                       OR EXISTS (SELECT 1 FROM mitgliedschaft m JOIN mitgliedschaftsstatus s ON s.mitgliedschaft_id = m.id
                                   WHERE m.partner_id = p_partner_id
                                     AND s.status IN ('beantragt', 'aktiv', 'ruhend')
                                     AND (upper_inf(s.gueltig) OR upper(s.gueltig) > current_date)) THEN
                        RAISE EXCEPTION 'Partner % hat eine laufende oder keine Mitgliedschaft und wird nicht anonymisiert.', p_partner_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF EXISTS (SELECT 1 FROM personendaten WHERE partner_id = p_partner_id)
                       OR EXISTS (SELECT 1 FROM anschrift_zustand z JOIN anschrift a ON a.id = z.anschrift_id WHERE a.partner_id = p_partner_id)
                       OR EXISTS (SELECT 1 FROM email_adresse_zustand z JOIN email_adresse e ON e.id = z.email_adresse_id WHERE e.partner_id = p_partner_id)
                       OR EXISTS (SELECT 1 FROM telefonnummer_zustand z JOIN telefonnummer t ON t.id = z.telefonnummer_id WHERE t.partner_id = p_partner_id)
                       OR EXISTS (SELECT 1 FROM einwilligung WHERE partner_id = p_partner_id)
                       OR EXISTS (SELECT 1 FROM kommunikationsvorgabe WHERE partner_id = p_partner_id)
                       OR EXISTS (SELECT 1 FROM notiz WHERE partner_id = p_partner_id)
                       OR EXISTS (SELECT 1 FROM merkmalswert_zustand z JOIN merkmalswert w ON w.id = z.merkmalswert_id
                                   LEFT JOIN mitgliedschaft m ON m.id = w.mitgliedschaft_id
                                   WHERE p_partner_id IN (w.partner_id, m.partner_id))
                       OR EXISTS (SELECT 1 FROM personenname WHERE partner_id = p_partner_id AND vorname IS DISTINCT FROM 'Anonymisiert')
                       OR EXISTS (SELECT 1 FROM organisationsname WHERE partner_id = p_partner_id AND name NOT LIKE 'Anonymisiert (%') THEN
                        RAISE EXCEPTION 'Die Stammdaten von Partner % sind noch nicht gelöscht; erst dann wird ihr Protokoll geschwärzt.', p_partner_id
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF p_anlass = 'vorschlag' THEN
                    -- Nur für die Einträge der aufgelösten Tabellen; die Nachfolgerin ki_vorschlag spart die Felder aus
                    IF p_partner_id IS NOT NULL OR to_regclass('fundus.aufnahmevorschlag') IS NOT NULL
                       OR to_regclass('fundus.belegvorschlag') IS NOT NULL THEN
                        RAISE EXCEPTION 'Vorschlagseinträge werden erst geschwärzt, wenn die alten Vorschlagstabellen aufgelöst sind.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF p_anlass = 'merkmalswerte' THEN
                    SELECT p.lfd_nr INTO falsch FROM aenderungsprotokoll p
                      LEFT JOIN LATERAL (
                            -- letzter bekannter Stand des Werts (beim Löschen: alt)
                            SELECT (coalesce(q.neu, q.alt) ->> 'gueltig')::daterange AS gueltig,
                                   (coalesce(q.neu, q.alt) ->> 'merkmalswert_id')::bigint AS merkmalswert_id
                              FROM aenderungsprotokoll q
                             WHERE q.tabelle = 'merkmalswert_zustand' AND q.datensatz = p.datensatz
                               AND coalesce(q.neu, q.alt) <> marke
                             ORDER BY q.lfd_nr DESC LIMIT 1) z ON true
                      LEFT JOIN merkmalswert w ON w.id = z.merkmalswert_id
                      LEFT JOIN merkmalsdefinition_zustand dz ON dz.merkmalsdefinition_id = w.merkmalsdefinition_id
                                                             AND dz.gueltig @> (upper(z.gueltig) - 1)
                      LEFT JOIN aufbewahrungsklasse k ON k.schluessel = dz.aufbewahrungsklasse
                     WHERE p.lfd_nr = ANY (nrn)
                       AND NOT (coalesce(p.alt, marke) = marke AND coalesce(p.neu, marke) = marke)
                       AND (EXISTS (SELECT 1 FROM merkmalswert_zustand mz WHERE mz.id::text = p.datensatz)
                            OR z.gueltig IS NULL OR upper_inf(z.gueltig) OR k.schluessel IS NULL OR k.frist_monate IS NULL
                            OR (CASE WHEN k.beginn = 'Ende des Kalenderjahres'
                                     THEN make_date(extract(year FROM upper(z.gueltig) - 1)::int + 1, 1, 1) + make_interval(months => k.frist_monate)
                                     ELSE upper(z.gueltig) + make_interval(months => k.frist_monate) END)::date > current_date)
                     ORDER BY 1 LIMIT 1;
                    IF FOUND THEN
                        RAISE EXCEPTION 'Protokolleintrag %: Der Merkmalswert ist nicht gelöscht oder seine Aufbewahrungsfrist läuft noch.', falsch
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSIF p_anlass = 'bankdaten' THEN
                    SELECT p.lfd_nr INTO falsch FROM aenderungsprotokoll p
                      JOIN bankverbindung_zustand bz ON bz.id::text = p.datensatz
                      JOIN bankverbindung b ON b.id = bz.bankverbindung_id
                     WHERE p.lfd_nr = ANY (nrn)
                       AND NOT (coalesce(p.alt, marke) = marke AND coalesce(p.neu, marke) = marke)
                       AND (b.geloescht_am IS NULL
                            OR (EXISTS (SELECT 1 FROM sepa_mandat_zustand mz WHERE mz.bankverbindung_id = b.id)
                                AND coalesce(bankverbindung_loeschbar_ab(b.id) > current_date, true)))
                     ORDER BY 1 LIMIT 1;
                    IF FOUND THEN
                        RAISE EXCEPTION 'Protokolleintrag %: Die Bankverbindung ist nicht gelöscht oder ihr Mandat noch in Frist.', falsch
                            USING ERRCODE = 'check_violation';
                    END IF;
                    -- Ein Zustand, den es nicht mehr gibt, kann nicht als gelöscht vermerkt sein
                    SELECT p.lfd_nr INTO falsch FROM aenderungsprotokoll p
                     WHERE p.lfd_nr = ANY (nrn)
                       AND NOT (coalesce(p.alt, marke) = marke AND coalesce(p.neu, marke) = marke)
                       AND NOT EXISTS (SELECT 1 FROM bankverbindung_zustand bz WHERE bz.id::text = p.datensatz)
                     ORDER BY 1 LIMIT 1;
                    IF FOUND THEN
                        RAISE EXCEPTION 'Protokolleintrag % gehört zu keiner vorhandenen Bankverbindung.', falsch USING ERRCODE = 'check_violation';
                    END IF;
                END IF;

                INSERT INTO protokoll_schwaerzung (anlass, partner_id, dokument_id, grund, lfd_nrn) VALUES (p_anlass, p_partner_id, p_dokument_id, p_grund, nrn);
                UPDATE aenderungsprotokoll
                   SET alt = CASE WHEN alt IS NULL THEN NULL ELSE marke END,
                       neu = CASE WHEN neu IS NULL THEN NULL ELSE marke END,
                       kommentar = NULL, bezug = NULL
                 WHERE lfd_nr = ANY (nrn);
                GET DIAGNOSTICS anzahl = ROW_COUNT;
                RETURN anzahl;
            END
            $$;
            REVOKE ALL ON FUNCTION protokoll_schwaerzen_kern(text, bigint, bigint, text, bigint[]) FROM PUBLIC;
        SQL);

        DB::statement(<<<'SQL'
            SELECT protokoll_schwaerzen_kern('vorschlag', NULL, NULL,
                       'KI-Vorschlagsfelder standen im Klartext im Protokoll (E-43); Tabellen in ki_vorschlag aufgegangen',
                       ARRAY(SELECT lfd_nr FROM aenderungsprotokoll WHERE tabelle IN ('aufnahmevorschlag', 'belegvorschlag')))
        SQL);
    }

    /** Der Hash des Umstellcodes gehört so wenig ins Protokoll wie die anderen Zugangs-Hashes */
    private function umstellcode(): void
    {
        DB::statement('DROP TRIGGER protokoll ON umstellcode');
        DB::statement('DROP TRIGGER kein_truncate ON umstellcode');
        Protokoll::fuehren('umstellcode', 'id', ['code_hash']);
    }
};

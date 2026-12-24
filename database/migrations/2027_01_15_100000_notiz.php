<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Notizen zur Person (Fachkonzept 5.4.10, 6.4; 20.11.2026): freier Text am Partner, z. B. der „Hinweis“
 * aus dem Altsystem (6.5) oder ein Kündigungsdatum, das nicht vor dem Austritt liegt.
 *
 * Notizen sind Ereignisdaten (6.4): einmal geschrieben, nie geändert. Darum darf die Anwendung anfügen und
 * lesen, aber nicht ändern. Löschen darf sie nur, weil die Anonymisierung (17.4, App\Datenschutz\Anonymisierung)
 * die Notizen einer Person mit ihren übrigen Stammdaten entfernen muss; die Oberfläche bietet kein Löschen an.
 *
 *   datum         Tag, auf den sich die Notiz bezieht (beim Import der Importtag). Wann sie erfasst
 *                 wurde und von wem, steht wie immer nur im Änderungsprotokoll (E-01).
 *   sichtbarkeit  Sichtbarkeitsstufe (5.4.10); vorerst nur „intern“ = wer Mitglieder sehen darf.
 *                 Weitere Stufen kommen mit eigener Migration, wenn sie gebraucht werden.
 *
 * Weil die Texte Personendaten enthalten, kommt die Tabelle in die Listen der Schwärzung
 * (protokoll_inhalt_partner, protokoll_schwaerzen_kern): Bei der Anonymisierung werden auch ihre
 * Protokolleinträge geschwärzt, und die Datenbank schwärzt erst, wenn die Notizen gelöscht sind.
 * Die beiden Funktionen sind unverändert aus 2027_01_10_100000_protokoll_schwaerzen_absichern übernommen,
 * nur um „notiz“ ergänzt.
 *
 * Kein Index auf partner_id: Die Ansicht liest die Notizen eines Partners, das sind wenige Zeilen in einer
 * kleinen Tabelle (Begründung in docs/technik/datenmodell.md › Indizes).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE notiz (
                id           bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                partner_id   bigint NOT NULL REFERENCES partner (id),
                datum        date   NOT NULL,
                text         text   NOT NULL CHECK (btrim(text) <> ''),
                sichtbarkeit text   NOT NULL DEFAULT 'intern' CHECK (sichtbarkeit IN ('intern'))
            )
        SQL);
        Protokoll::fuehren('notiz');
        Rechte::anfuegen('notiz');
        // Nur für die Anonymisierung (siehe oben); ändern bleibt verboten
        DB::statement('GRANT DELETE ON TABLE notiz TO '.Rechte::ANWENDUNG);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION protokoll_inhalt_partner(p_tabelle text, p_inhalt jsonb) RETURNS bigint
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
              SELECT CASE
                WHEN p_inhalt IS NULL THEN NULL
                WHEN p_tabelle IN ('personenname', 'personendaten', 'organisationsname', 'einwilligung', 'kommunikationsvorgabe', 'notiz')
                  THEN (p_inhalt ->> 'partner_id')::bigint
                WHEN p_tabelle IN ('anschrift_zustand', 'adressabgleich_ergebnis')
                  THEN (SELECT a.partner_id FROM anschrift a WHERE a.id = (p_inhalt ->> 'anschrift_id')::bigint)
                WHEN p_tabelle = 'email_adresse_zustand'
                  THEN (SELECT e.partner_id FROM email_adresse e WHERE e.id = (p_inhalt ->> 'email_adresse_id')::bigint)
                WHEN p_tabelle = 'telefonnummer_zustand'
                  THEN (SELECT t.partner_id FROM telefonnummer t WHERE t.id = (p_inhalt ->> 'telefonnummer_id')::bigint)
                WHEN p_tabelle = 'merkmalswert_zustand'
                  THEN (SELECT coalesce(w.partner_id, m.partner_id) FROM merkmalswert w
                          LEFT JOIN mitgliedschaft m ON m.id = w.mitgliedschaft_id
                         WHERE w.id = (p_inhalt ->> 'merkmalswert_id')::bigint)
                WHEN p_tabelle = 'bankverbindung_zustand'
                  THEN (SELECT b.partner_id FROM bankverbindung b WHERE b.id = (p_inhalt ->> 'bankverbindung_id')::bigint)
              END
            $$;
            REVOKE ALL ON FUNCTION protokoll_inhalt_partner(text, jsonb) FROM PUBLIC;
        SQL);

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

                IF p_anlass <> 'dokument' THEN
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
    }
};

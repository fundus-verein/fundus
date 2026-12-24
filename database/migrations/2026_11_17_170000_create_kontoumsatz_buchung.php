<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Kontoumsatz, Buchung und Buchungszeile (Fachkonzept 5.4.11, 10.3 bis 10.5, 10.8).
 *
 *   Kontoumsatz   = Was ist auf dem Konto passiert? (Sicht der Bank, unveränderlich)
 *   Buchung       = Was bedeutet das fachlich? (Klammer um einen Vorgang, 1..n Umsätze)
 *   Buchungszeile = Wie verteilt sich der Betrag auf Kategorie und Sphäre?
 *
 * Die Integritätsregeln prüft die Datenbank selbst, nicht nur das Programm:
 *   I12  kein Umsatz und keine Buchung in einem abgeschlossenen Geschäftsjahr
 *   I15  Summe der Zeilen = Summe der Umsätze (Verrechnung: Summe 0)
 *   I16  ein Umsatz gehört zu höchstens einer Buchung (ohne Buchung: Klärungsliste)
 *   I17  Zeilen nie „neutral“; ein Geldtransfer hat keine Zeilen
 *   I19  eine festgeschriebene Buchung ändert sich nicht mehr
 *   I48  eine Barkasse ist an keinem Tag im Minus
 *   E-30 ein Kontoumsatz ändert sich nur, wenn er von Hand erfasst und noch nicht gebucht ist
 *
 * Die Summenregeln (I15, I48) laufen als aufgeschobene Constraint-Trigger erst beim COMMIT:
 * Eine Buchung entsteht in mehreren Schritten (Kopf, Umsätze, Zeilen), und erst am Ende muss
 * alles zusammenpassen.
 *
 * Belege, Festschreiben und Storno folgen in einer eigenen Migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->kontoumsatz();
        $this->buchung();
        $this->summenregeln();
        $this->barkasse();

        foreach (['kontoumsatz', 'buchung', 'buchungszeile'] as $tabelle) {
            Protokoll::fuehren($tabelle);
        }
        Protokoll::fuehren('buchung_kontoumsatz', 'kontoumsatz_id');

        // Ändern und Löschen begrenzen die Trigger: Kontoumsätze nur von Hand erfasste und
        // ungebuchte (E-30), Buchungen nur bis zum Festschreiben (10.5, I19).
        Rechte::schreiben('kontoumsatz', 'buchung', 'buchung_kontoumsatz', 'buchungszeile');
    }

    private function kontoumsatz(): void
    {
        // Gegenpartei, Verwendungszweck und Bankreferenz sind eine Momentaufnahme (G6): So stand es
        // auf dem Auszug, unabhängig davon, was später über den Partner bekannt wird.
        DB::statement(<<<'SQL'
            CREATE TABLE kontoumsatz (
                id                bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                geldkonto_id      bigint        NOT NULL REFERENCES geldkonto (id),
                buchungstag       date          NOT NULL,
                wertstellung      date,
                betrag            numeric(14,2) NOT NULL CHECK (betrag <> 0),   -- mit Vorzeichen: + Zugang, − Abgang
                gegenpartei_name  text,
                gegenpartei_iban  text          CHECK (gegenpartei_iban ~ '^[A-Z]{2}[0-9]{2}[A-Z0-9]{11,30}$'),
                verwendungszweck  text,
                bankreferenz      text,
                herkunft          text          NOT NULL CHECK (herkunft IN ('Import', 'manuell')),
                angelegt_am       timestamptz   NOT NULL DEFAULT now()
            )
        SQL);

        // Eingelesene Umsätze stehen so auf dem Kontoauszug und ändern sich nie. Von Hand erfasste
        // (Barkasse, Konten ohne Auszugsdatei) darf die Kasse ändern oder löschen, solange sie in
        // keiner Buchung stecken (Entscheidung 17.11.2026, E-30). Den alten Stand hält das
        // Änderungsprotokoll fest.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION kontoumsatz_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                jahr record;
            BEGIN
                IF TG_OP IN ('UPDATE', 'DELETE') THEN
                    IF OLD.herkunft <> 'manuell' THEN
                        RAISE EXCEPTION 'Eingelesene Kontoumsätze stehen so auf dem Kontoauszug und lassen sich nicht ändern.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF EXISTS (SELECT 1 FROM buchung_kontoumsatz WHERE kontoumsatz_id = OLD.id) THEN
                        RAISE EXCEPTION 'Der Kontoumsatz ist schon gebucht; erst die Buchung verwerfen.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    SELECT bezeichnung, status INTO jahr FROM geschaeftsjahr WHERE zeitraum @> OLD.buchungstag;
                    IF jahr.status = 'abgeschlossen' THEN
                        RAISE EXCEPTION 'Geschäftsjahr % ist abgeschlossen (I12).', jahr.bezeichnung
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                IF TG_OP = 'UPDATE' AND NEW.herkunft <> OLD.herkunft THEN
                    RAISE EXCEPTION 'Die Herkunft eines Kontoumsatzes ändert sich nicht.'
                        USING ERRCODE = 'check_violation';
                END IF;

                -- Ein Umsatz braucht ein Geschäftsjahr (sonst fehlt der Anfangsbestand), und das
                -- darf nicht abgeschlossen sein (I12).
                SELECT bezeichnung, status INTO jahr FROM geschaeftsjahr WHERE zeitraum @> NEW.buchungstag;
                IF NOT FOUND THEN
                    RAISE EXCEPTION 'Für den % gibt es kein Geschäftsjahr.', to_char(NEW.buchungstag, 'DD.MM.YYYY')
                        USING ERRCODE = 'check_violation';
                END IF;
                IF jahr.status = 'abgeschlossen' THEN
                    RAISE EXCEPTION 'Geschäftsjahr % ist abgeschlossen (I12).', jahr.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER kontoumsatz_pruefen
                BEFORE INSERT OR UPDATE OR DELETE ON kontoumsatz
                FOR EACH ROW EXECUTE FUNCTION kontoumsatz_pruefen();
        SQL);
    }

    private function buchung(): void
    {
        // Das Geschäftsjahr steht in der Buchung, obwohl es aus dem Datum folgt: So ist die Frage
        // "welche Buchungen gehören zu 2027?" eindeutig, und der Trigger prüft, dass beides passt.
        DB::statement(<<<'SQL'
            CREATE TABLE buchung (
                id                     bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                geschaeftsjahr_id      bigint      NOT NULL REFERENCES geschaeftsjahr (id),
                buchungsdatum          date        NOT NULL,
                buchungsart            text        NOT NULL CHECK (buchungsart IN ('Einnahme/Ausgabe', 'Geldtransfer', 'Verrechnung')),
                buchungstext           text        NOT NULL CHECK (btrim(buchungstext) <> ''),
                status                 text        NOT NULL DEFAULT 'erfasst' CHECK (status IN ('erfasst', 'festgeschrieben')),
                -- Fehler aus einem Vorjahr werden im laufenden Jahr korrigiert und verweisen auf die
                -- ursprüngliche Buchung (10.8); die Jahresberichte weisen sie gesondert aus.
                vorjahreskorrektur_von bigint      REFERENCES buchung (id),
                angelegt_am            timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        // I16: Ein Umsatz steckt in höchstens einer Buchung. Mit dem Storno (nächste Migration)
        // wird daraus "höchstens einer nicht stornierten Buchung".
        DB::statement(<<<'SQL'
            CREATE TABLE buchung_kontoumsatz (
                buchung_id     bigint NOT NULL REFERENCES buchung (id),
                kontoumsatz_id bigint NOT NULL UNIQUE REFERENCES kontoumsatz (id),
                PRIMARY KEY (buchung_id, kontoumsatz_id)
            )
        SQL);

        // Sphäre und Aufteilungsschlüssel sind eine Momentaufnahme (G6): Was die Kasse beim
        // Buchen gewählt hat, bleibt, auch wenn sich später der Vorschlag der Kategorie ändert.
        // Der Schlüssel steht nur zur Information da (aus welchem Schlüssel die Aufteilung kam).
        DB::statement(<<<'SQL'
            CREATE TABLE buchungszeile (
                id                       bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                buchung_id               bigint        NOT NULL REFERENCES buchung (id),
                betrag                   numeric(14,2) NOT NULL CHECK (betrag <> 0),
                buchungskategorie_id     bigint        NOT NULL REFERENCES buchungskategorie (id),
                -- I17: "neutral" gibt es nur für Geldtransfers, und die haben keine Zeilen
                sphaere                  text          NOT NULL REFERENCES sphaere (schluessel) CHECK (sphaere <> 'neutral'),
                aufteilungsschluessel_id bigint        REFERENCES aufteilungsschluessel (id),
                partner_id               bigint        REFERENCES partner (id),
                text                     text
            )
        SQL);

        DB::unprepared(<<<'SQL'
            -- Kopf der Buchung: Geschäftsjahr passt zum Datum, ist nicht abgeschlossen (I12),
            -- festgeschriebene Buchungen sind unveränderlich (I19).
            CREATE FUNCTION buchung_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                jahr      record;
                vorjahr   record;
            BEGIN
                IF TG_OP IN ('UPDATE', 'DELETE') AND OLD.status = 'festgeschrieben' THEN
                    RAISE EXCEPTION 'Buchung % ist festgeschrieben und lässt sich nur noch stornieren (I19).', OLD.id
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;

                SELECT bezeichnung, status, zeitraum INTO jahr FROM geschaeftsjahr WHERE id = NEW.geschaeftsjahr_id;
                IF NOT jahr.zeitraum @> NEW.buchungsdatum THEN
                    RAISE EXCEPTION 'Das Buchungsdatum % liegt nicht im Geschäftsjahr %.', to_char(NEW.buchungsdatum, 'DD.MM.YYYY'), jahr.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                IF jahr.status = 'abgeschlossen' THEN
                    RAISE EXCEPTION 'Geschäftsjahr % ist abgeschlossen (I12).', jahr.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.vorjahreskorrektur_von IS NOT NULL THEN
                    SELECT j.zeitraum INTO vorjahr
                      FROM buchung b JOIN geschaeftsjahr j ON j.id = b.geschaeftsjahr_id
                     WHERE b.id = NEW.vorjahreskorrektur_von;
                    IF upper(vorjahr.zeitraum) > lower(jahr.zeitraum) THEN
                        RAISE EXCEPTION 'Eine Vorjahreskorrektur verweist auf eine Buchung aus einem früheren Geschäftsjahr.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER buchung_schuetzen
                BEFORE INSERT OR UPDATE OR DELETE ON buchung
                FOR EACH ROW EXECUTE FUNCTION buchung_schuetzen();

            -- Zeilen und Umsatzzuordnung: nur an einer Buchung, die noch nicht festgeschrieben ist (I19).
            CREATE FUNCTION buchungsteil_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF EXISTS (
                    SELECT 1 FROM buchung
                     WHERE status = 'festgeschrieben'
                       AND id IN (CASE WHEN TG_OP <> 'INSERT' THEN OLD.buchung_id END,
                                  CASE WHEN TG_OP <> 'DELETE' THEN NEW.buchung_id END)
                ) THEN
                    RAISE EXCEPTION 'Die Buchung ist festgeschrieben und lässt sich nur noch stornieren (I19).'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN CASE WHEN TG_OP = 'DELETE' THEN OLD ELSE NEW END;
            END
            $$;

            CREATE TRIGGER buchungsteil_schuetzen
                BEFORE INSERT OR UPDATE OR DELETE ON buchungszeile
                FOR EACH ROW EXECUTE FUNCTION buchungsteil_schuetzen();
            CREATE TRIGGER buchungsteil_schuetzen
                BEFORE INSERT OR UPDATE OR DELETE ON buchung_kontoumsatz
                FOR EACH ROW EXECUTE FUNCTION buchungsteil_schuetzen();
        SQL);
    }

    /**
     * I15 und I17 und die Form je Buchungsart, geprüft beim COMMIT für jede berührte Buchung:
     *
     *   Einnahme/Ausgabe  mindestens ein Umsatz und eine Zeile, Summe der Zeilen = Summe der Umsätze
     *   Geldtransfer      mindestens zwei Umsätze mit Summe 0, keine Zeilen (keine Einnahme, keine Ausgabe)
     *   Verrechnung       kein Umsatz, mindestens zwei Zeilen mit Summe 0 (z. B. Sachspende, 9.1)
     *
     * Außerdem: Alle Umsätze liegen im Geschäftsjahr der Buchung (sonst stimmten Jahresergebnis
     * und Bestand nicht überein; über den Jahreswechsel läuft Geld über "Geld unterwegs", 10.5),
     * und jede Kategorie gilt am Buchungsdatum.
     */
    private function summenregeln(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_buchung(p_id bigint) RETURNS void
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                b              record;
                zeilen         integer;
                umsaetze       integer;
                summe_zeilen   numeric;
                summe_umsaetze numeric;
            BEGIN
                SELECT * INTO b FROM buchung WHERE id = p_id;
                IF NOT FOUND THEN
                    RETURN;   -- verworfen, nichts zu prüfen
                END IF;

                SELECT count(*), coalesce(sum(betrag), 0) INTO zeilen, summe_zeilen
                  FROM buchungszeile WHERE buchung_id = p_id;
                SELECT count(*), coalesce(sum(u.betrag), 0) INTO umsaetze, summe_umsaetze
                  FROM buchung_kontoumsatz bk JOIN kontoumsatz u ON u.id = bk.kontoumsatz_id
                 WHERE bk.buchung_id = p_id;

                IF b.buchungsart = 'Einnahme/Ausgabe' AND (umsaetze = 0 OR zeilen = 0) THEN
                    RAISE EXCEPTION 'Buchung „%“: Eine Einnahme oder Ausgabe braucht mindestens einen Kontoumsatz und eine Buchungszeile.', b.buchungstext
                        USING ERRCODE = 'check_violation';
                END IF;
                IF b.buchungsart = 'Geldtransfer' AND (umsaetze < 2 OR zeilen > 0) THEN
                    RAISE EXCEPTION 'Buchung „%“: Ein Geldtransfer verbindet mindestens zwei Kontoumsätze und hat keine Buchungszeilen (I17).', b.buchungstext
                        USING ERRCODE = 'check_violation';
                END IF;
                IF b.buchungsart = 'Verrechnung' AND (umsaetze > 0 OR zeilen < 2) THEN
                    RAISE EXCEPTION 'Buchung „%“: Eine Verrechnung bewegt kein Geld (kein Kontoumsatz) und hat mindestens zwei Zeilen.', b.buchungstext
                        USING ERRCODE = 'check_violation';
                END IF;
                IF summe_zeilen <> summe_umsaetze THEN
                    RAISE EXCEPTION 'Buchung „%“: Die Zeilen ergeben % €, die Kontoumsätze % € (I15).', b.buchungstext, summe_zeilen, summe_umsaetze
                        USING ERRCODE = 'check_violation';
                END IF;

                IF EXISTS (
                    SELECT 1 FROM buchung_kontoumsatz bk
                      JOIN kontoumsatz u ON u.id = bk.kontoumsatz_id
                      JOIN geschaeftsjahr j ON j.id = b.geschaeftsjahr_id
                     WHERE bk.buchung_id = p_id AND NOT j.zeitraum @> u.buchungstag
                ) THEN
                    RAISE EXCEPTION 'Buchung „%“: Alle Kontoumsätze müssen im Geschäftsjahr der Buchung liegen.', b.buchungstext
                        USING ERRCODE = 'check_violation';
                END IF;

                IF EXISTS (
                    SELECT 1 FROM buchungszeile z
                     WHERE z.buchung_id = p_id
                       AND NOT EXISTS (SELECT 1 FROM buchungskategorie_zustand k
                                        WHERE k.buchungskategorie_id = z.buchungskategorie_id
                                          AND k.gueltig @> b.buchungsdatum)
                ) THEN
                    RAISE EXCEPTION 'Buchung „%“: Eine Kategorie gilt am % nicht.', b.buchungstext, to_char(b.buchungsdatum, 'DD.MM.YYYY')
                        USING ERRCODE = 'check_violation';
                END IF;
            END
            $$;

            CREATE FUNCTION buchung_summen_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_TABLE_NAME = 'buchung' THEN
                    IF TG_OP <> 'DELETE' THEN
                        PERFORM pruefe_buchung(NEW.id);
                    END IF;
                ELSE
                    IF TG_OP <> 'INSERT' THEN
                        PERFORM pruefe_buchung(OLD.buchung_id);
                    END IF;
                    IF TG_OP <> 'DELETE' THEN
                        PERFORM pruefe_buchung(NEW.buchung_id);
                    END IF;
                END IF;
                RETURN NULL;
            END
            $$;

            CREATE CONSTRAINT TRIGGER buchung_summen_pruefen
                AFTER INSERT OR UPDATE ON buchung
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION buchung_summen_pruefen();
            CREATE CONSTRAINT TRIGGER buchung_summen_pruefen
                AFTER INSERT OR UPDATE OR DELETE ON buchungszeile
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION buchung_summen_pruefen();
            CREATE CONSTRAINT TRIGGER buchung_summen_pruefen
                AFTER INSERT OR UPDATE OR DELETE ON buchung_kontoumsatz
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION buchung_summen_pruefen();
        SQL);
    }

    /**
     * I48: Eine Barkasse ist an keinem Tag im Minus. Geprüft wird der Bestand am Ende jedes Tages
     * ab dem Tag des neuen Umsatzes (Barbewegungen werden tagesgenau erfasst, die Reihenfolge
     * innerhalb eines Tages ist nicht bekannt). Auch ein nachträglich erfasster früherer Umsatz
     * kann einen späteren Tag ins Minus bringen; darum alle Tage danach.
     */
    private function barkasse(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_barkasse(p_konto bigint, p_ab date) RETURNS void
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                anfang  numeric;
                minus   record;
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM geldkonto WHERE id = p_konto AND kontoart = 'Barkasse') THEN
                    RETURN;
                END IF;

                -- Eröffnungssaldo des ersten Geschäftsjahres in Fundus (10.8), sonst 0
                SELECT e.betrag INTO anfang
                  FROM eroeffnungssaldo e JOIN geschaeftsjahr j ON j.id = e.geschaeftsjahr_id
                 WHERE e.geldkonto_id = p_konto
                 ORDER BY lower(j.zeitraum)
                 LIMIT 1;

                SELECT tag, stand INTO minus FROM (
                    SELECT buchungstag AS tag,
                           coalesce(anfang, 0) + sum(sum(betrag)) OVER (ORDER BY buchungstag) AS stand
                      FROM kontoumsatz
                     WHERE geldkonto_id = p_konto
                     GROUP BY buchungstag
                ) bestand
                 WHERE tag >= p_ab AND stand < 0
                 ORDER BY tag
                 LIMIT 1;

                IF FOUND THEN
                    RAISE EXCEPTION 'Die Barkasse wäre am % mit % € im Minus (I48).', to_char(minus.tag, 'DD.MM.YYYY'), minus.stand
                        USING ERRCODE = 'check_violation';
                END IF;
            END
            $$;

            -- Auch Ändern und Löschen eines Zugangs kann einen späteren Tag ins Minus bringen.
            CREATE FUNCTION barkasse_nie_negativ() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP <> 'INSERT' THEN
                    PERFORM pruefe_barkasse(OLD.geldkonto_id, OLD.buchungstag);
                END IF;
                IF TG_OP <> 'DELETE' THEN
                    PERFORM pruefe_barkasse(NEW.geldkonto_id, NEW.buchungstag);
                END IF;
                RETURN NULL;
            END
            $$;

            CREATE CONSTRAINT TRIGGER barkasse_nie_negativ
                AFTER INSERT OR UPDATE OR DELETE ON kontoumsatz
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION barkasse_nie_negativ();
        SQL);
    }
};

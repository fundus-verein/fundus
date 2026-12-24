<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eingang erkennen und vorbelegen (Fachkonzept 10.6.1, 11.7, 11.9; 21.11.2026).
 *
 *   eingangserkennung    je neu eingegangener Dokumentversion ein Lauf im Hintergrund: Seiten lesen (QR-Code, Text,
 *                        Leerseite) und, wenn eingeschaltet, das lokale Sprachmodell fragen, wo ein Schriftstück beginnt
 *                        und welche Art es ist. Hält Stand, Versuche und Fehler, damit ein ausgefallener Dienst später
 *                        nachgeholt wird.
 *   stapelseite          bekommt den Hinweis des Sprachmodells (ki_beginnt, ki_dokumentart) und die Art, die der Mensch
 *                        in der Eingangsmaske für den Teil gewählt hat (art_gewaehlt). Die Wahl wird sofort gespeichert,
 *                        damit der Hintergrund für eine Rechnung schon die Belegfelder lesen kann, bevor abgelegt wird.
 *   beleg                bekommt Rechnungsnummer und IBAN des Zahlungsempfängers (verschlüsselt mit Suchwert wie am
 *                        Kontoumsatz, E-08). Daran erkennt Fundus den passenden Kontoumsatz, doppelte Rechnungen und eine
 *                        geänderte IBAN (Schutz vor Rechnungsbetrug, 10.6.1).
 *   belegvorschlag       je Teil eines Eingangs (Version + Seiten) die vorgeschlagenen Belegfelder mit Quelle je Feld
 *                        (E-Rechnung, GiroCode, Sprachmodell), Kategorie und Hinweisen; verschlüsselt, nur Vorschlag (I35).
 *                        Nach dem Anlegen des Belegs bleiben nur Ergebnis und Namen der geänderten Felder (Trefferquote).
 *
 * Der gelesene Text wird nirgends gespeichert, wie bei der Stapelerkennung und der Aufnahme.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->erkennung();
        $this->seiten();
        $this->beleg();
        $this->vorschlag();
    }

    private function erkennung(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE eingangserkennung (
                dokumentversion_id bigint      PRIMARY KEY REFERENCES dokumentversion (id) ON DELETE CASCADE,
                -- in Arbeit: der Lauf rechnet; fertig: Seiten gelesen (stapelanalyse liegt vor); fehler: später noch einmal
                status             text        NOT NULL CHECK (status IN ('in_arbeit', 'fertig', 'fehler')),
                -- womit gelesen wurde, z. B. „QR + Text + ollama:qwen3:4b“ (11.9: Verfahren am Vorschlag)
                verfahren          text        CHECK (btrim(verfahren) <> ''),
                fehler             text,
                versuche           smallint    NOT NULL DEFAULT 1 CHECK (versuche BETWEEN 1 AND 10),
                naechster_versuch  timestamptz,
                dauer_ms           integer     CHECK (dauer_ms >= 0),
                CONSTRAINT eingangserkennung_fehler CHECK (status <> 'fehler' OR fehler IS NOT NULL)
            )
        SQL);
        // Die Suche nach fälligen Versuchen läuft jede Minute
        DB::statement("CREATE INDEX eingangserkennung_offen_index ON eingangserkennung (naechster_versuch) WHERE status <> 'fertig'");

        Protokoll::fuehren('eingangserkennung', 'dokumentversion_id');
        // Löschen nur über die Dokumentversion (Kaskade)
        DB::statement('GRANT SELECT, INSERT, UPDATE ON TABLE eingangserkennung TO '.Rechte::ANWENDUNG);
    }

    private function seiten(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE stapelseite
                -- Hinweis des Sprachmodells: beginnt hier ein neues Schriftstück? Nur bei Seiten ohne Code und Trennblatt gefragt
                ADD COLUMN ki_beginnt     boolean,
                -- Art, die das Sprachmodell für das Schriftstück ab dieser Seite vorschlägt
                ADD COLUMN ki_dokumentart text REFERENCES dokumentart (schluessel),
                -- Art, die der Mensch in der Eingangsmaske gewählt hat (an der ersten Seite des Teils)
                ADD COLUMN art_gewaehlt   text REFERENCES dokumentart (schluessel)
        SQL);
        DB::statement('GRANT UPDATE (art_gewaehlt) ON stapelseite TO '.Rechte::ANWENDUNG);
    }

    private function beleg(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE beleg
                ADD COLUMN rechnungsnummer     text CHECK (btrim(rechnungsnummer) <> ''),
                ADD COLUMN iban_verschluesselt text,
                ADD COLUMN iban_suchwert       text,
                ADD CONSTRAINT beleg_iban_mit_suchwert CHECK ((iban_verschluesselt IS NULL) = (iban_suchwert IS NULL))
        SQL);

        // I19 auch für die neuen Angaben: Am Beleg einer festgeschriebenen Buchung ändert sich nichts mehr außer dem
        // Ablageort. Storno und Eigenbeleg-Bestätigung prüft weiter beleg_schuetzen.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION beleg_zahlung_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF (NEW.rechnungsnummer, NEW.iban_verschluesselt, NEW.iban_suchwert)
                   IS DISTINCT FROM (OLD.rechnungsnummer, OLD.iban_verschluesselt, OLD.iban_suchwert)
                   AND EXISTS (SELECT 1 FROM belegverknuepfung v JOIN buchung b ON b.id = v.buchung_id
                                WHERE v.beleg_id = OLD.id AND b.status = 'festgeschrieben') THEN
                    RAISE EXCEPTION 'Beleg % gehört zu einer festgeschriebenen Buchung; nur der Ablageort darf sich ändern (I19).', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER beleg_zahlung_schuetzen
                BEFORE UPDATE OF rechnungsnummer, iban_verschluesselt, iban_suchwert ON beleg
                FOR EACH ROW EXECUTE FUNCTION beleg_zahlung_schuetzen();
        SQL);
        DB::statement('GRANT UPDATE (rechnungsnummer, iban_verschluesselt, iban_suchwert) ON beleg TO '.Rechte::ANWENDUNG);
    }

    private function vorschlag(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE belegvorschlag (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                -- der Eingang (bei einem Stapel die Stapel-Version) und die Seiten des Teils, in Seitenreihenfolge
                dokumentversion_id bigint      NOT NULL REFERENCES dokumentversion (id) ON DELETE CASCADE,
                seiten             integer[]   NOT NULL CHECK (cardinality(seiten) > 0 AND array_position(seiten, NULL) IS NULL),
                status             text        NOT NULL CHECK (status IN ('in_arbeit', 'fertig', 'fehler')),
                -- womit gelesen wurde, z. B. „zugferd+girocode+tesseract+ollama:qwen3:4b“
                verfahren          text        NOT NULL CHECK (btrim(verfahren) <> ''),
                -- verschlüsseltes JSON {felder, quellen, kategorie, hinweise}; leer bei Fehler und nach dem Ergebnis
                felder             text,
                fehler             text,
                versuche           smallint    NOT NULL DEFAULT 1 CHECK (versuche BETWEEN 1 AND 10),
                naechster_versuch  timestamptz,
                dauer_ms           integer     CHECK (dauer_ms >= 0),
                ergebnis           text        CHECK (ergebnis IN ('uebernommen', 'geaendert')),
                -- Namen der Felder, die der Mensch anders gespeichert hat als vorgeschlagen (keine Werte)
                geaenderte_felder  text[],
                beleg_id           bigint      REFERENCES beleg (id),
                UNIQUE (dokumentversion_id, seiten),
                CONSTRAINT belegvorschlag_ergebnis CHECK (
                    (ergebnis IS NULL AND geaenderte_felder IS NULL AND beleg_id IS NULL)
                    OR (ergebnis IS NOT NULL AND geaenderte_felder IS NOT NULL AND beleg_id IS NOT NULL AND felder IS NULL AND status = 'fertig')),
                CONSTRAINT belegvorschlag_fehler CHECK (status <> 'fehler' OR (fehler IS NOT NULL AND felder IS NULL))
            )
        SQL);
        DB::statement("CREATE INDEX belegvorschlag_offen_index ON belegvorschlag (naechster_versuch) WHERE status <> 'fertig'");

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION belegvorschlag_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF OLD.ergebnis IS NOT NULL THEN
                    RAISE EXCEPTION 'Das Ergebnis dieses Vorschlags steht schon fest.' USING ERRCODE = 'check_violation';
                END IF;
                IF (NEW.dokumentversion_id, NEW.seiten) IS DISTINCT FROM (OLD.dokumentversion_id, OLD.seiten) THEN
                    RAISE EXCEPTION 'Ein Vorschlag gehört fest zu seinem Teil des Eingangs.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER belegvorschlag_schuetzen
                BEFORE UPDATE ON belegvorschlag
                FOR EACH ROW EXECUTE FUNCTION belegvorschlag_schuetzen();
        SQL);

        Protokoll::fuehren('belegvorschlag');
        DB::statement('GRANT SELECT, INSERT, UPDATE ON TABLE belegvorschlag TO '.Rechte::ANWENDUNG);
        DB::statement('GRANT USAGE ON SEQUENCE belegvorschlag_id_seq TO '.Rechte::ANWENDUNG);
    }
};

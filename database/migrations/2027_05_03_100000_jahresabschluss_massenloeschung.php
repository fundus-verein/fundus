<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Jahresabschluss und Massenlöschung mit Vier-Augen-Freigabe (Fachkonzept 4.2, 10.8, 17.4; I12, I63, I64;
 * 6.12.2026, Export mit Bankdaten bleibt ohne Freigabe).
 *
 *   geschaeftsjahr            Statusfolge in der Datenbank: offen ⇄ in Prüfung → abgeschlossen. Abgeschlossen ist
 *                             endgültig, und abschließen lässt sich nur ein Jahr ohne nicht festgeschriebene Buchung.
 *   geschaeftsjahr_aenderung  Antrag, ein Geschäftsjahr abzuschließen; Entscheidung als einmal setzbare
 *                             Abschluss-Spalten (E-37), Aufbau wie rolle_recht_aenderung.
 *   massenloeschung           Antrag, auf einmal alle fälligen Bankdaten oder Merkmalswerte der Löschliste zu löschen,
 *                             mit der Liste der betroffenen Datensätze als Momentaufnahme; Entscheidung ebenso.
 *
 * Ist die Freigabe aus (freigabe.jahresabschluss, freigabe.massenloeschung), wird der Antrag sofort umgesetzt und
 * steht als „ohne Zweitfreigabe“ in der Sicht nachkontrolle.
 */
return new class extends Migration
{
    private const ENTSCHEIDUNG = ['entschieden_am', 'entscheidung', 'entschieden_von', 'ablehnungsgrund', 'ergebnis'];

    public function up(): void
    {
        $this->statusfolge();
        $this->antrag('geschaeftsjahr_aenderung', <<<'SQL'
                geschaeftsjahr_id  bigint      NOT NULL REFERENCES geschaeftsjahr (id),
        SQL, "'Kassenbuch: Antrag, ein Geschäftsjahr abzuschließen, mit Entscheidung (Fachkonzept 10.8, I63, I64)'");
        DB::statement('CREATE INDEX geschaeftsjahr_aenderung_geschaeftsjahr ON geschaeftsjahr_aenderung (geschaeftsjahr_id)');
        DB::statement('CREATE UNIQUE INDEX geschaeftsjahr_aenderung_ein_offener ON geschaeftsjahr_aenderung (geschaeftsjahr_id) WHERE entschieden_am IS NULL');

        $this->antrag('massenloeschung', <<<'SQL'
                art                text        NOT NULL CHECK (art IN ('bankdaten', 'merkmalswerte')),
                -- Momentaufnahme beim Antrag: bankverbindung.id bzw. merkmalswert_zustand.id; gelöscht wird nur, was davon noch fällig ist
                datensaetze        bigint[]    NOT NULL CHECK (cardinality(datensaetze) > 0),
        SQL, "'Datenschutz: Antrag, fällige Bankdaten oder Merkmalswerte auf einmal zu löschen, mit Entscheidung (Fachkonzept 17.4, I63, I64)'");
        DB::statement('CREATE UNIQUE INDEX massenloeschung_ein_offener ON massenloeschung (art) WHERE entschieden_am IS NULL');

        // Nachkontrolle (I64): die übrigen Zweige bleiben, wie sie sind
        $bisher = rtrim((string) DB::scalar("select pg_get_viewdef('nachkontrolle'::regclass, true)"), "; \n");
        DB::statement("CREATE OR REPLACE VIEW nachkontrolle AS {$bisher}
            UNION ALL
            SELECT 'jahresabschluss'::text, a.id, a.beantragt_von, a.beantragt_am,
                   'Geschäftsjahr ' || g.bezeichnung || ' abgeschlossen' || coalesce(' (' || a.ergebnis || ')', '')
              FROM geschaeftsjahr_aenderung a JOIN geschaeftsjahr g ON g.id = a.geschaeftsjahr_id WHERE a.ohne_zweitfreigabe
            UNION ALL
            SELECT 'massenloeschung'::text, m.id, m.beantragt_von, m.beantragt_am,
                   CASE m.art WHEN 'bankdaten' THEN 'Bankdaten nach Frist gelöscht: ' ELSE 'Merkmalswerte nach Frist gelöscht: ' END
                   || coalesce(m.ergebnis, cardinality(m.datensaetze)::text)
              FROM massenloeschung m WHERE m.ohne_zweitfreigabe");
    }

    /** Antragstabelle mit Begründung, Antrag, Einrichtungskennzeichen und Entscheidung (Muster rolle_recht_aenderung). */
    private function antrag(string $tabelle, string $eigeneSpalten, string $kommentar): void
    {
        DB::statement(<<<SQL
            CREATE TABLE {$tabelle} (
                id                 bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                {$eigeneSpalten}
                begruendung        text        NOT NULL CHECK (btrim(begruendung) <> ''),
                beantragt_von      bigint      NOT NULL REFERENCES users (id),
                beantragt_am       timestamptz NOT NULL DEFAULT now(),
                ohne_zweitfreigabe boolean     NOT NULL DEFAULT false,
                in_einrichtung     boolean     NOT NULL DEFAULT false,
                entschieden_am     timestamptz,
                entscheidung       text        CHECK (entscheidung IN ('umgesetzt', 'abgelehnt', 'zurueckgezogen')),
                entschieden_von    bigint      REFERENCES users (id),
                ablehnungsgrund    text,
                -- Was die Umsetzung bewirkt hat, z. B. „12 Buchungen festgeschrieben“ oder „37 gelöscht“
                ergebnis           text,
                CONSTRAINT {$tabelle}_vier_augen CHECK (entschieden_von IS DISTINCT FROM beantragt_von),
                CONSTRAINT {$tabelle}_einrichtung CHECK (NOT in_einrichtung OR ohne_zweitfreigabe),
                CONSTRAINT {$tabelle}_entscheidung CHECK (
                    (entschieden_am IS NULL AND entscheidung IS NULL AND entschieden_von IS NULL AND NOT ohne_zweitfreigabe)
                    OR (entscheidung = 'umgesetzt' AND ohne_zweitfreigabe AND entschieden_von IS NULL AND entschieden_am IS NOT NULL)
                    OR (entscheidung IN ('umgesetzt', 'abgelehnt') AND NOT ohne_zweitfreigabe AND entschieden_von IS NOT NULL AND entschieden_am IS NOT NULL)
                    OR (entscheidung = 'zurueckgezogen' AND NOT ohne_zweitfreigabe AND entschieden_von IS NULL AND entschieden_am IS NOT NULL)),
                CONSTRAINT {$tabelle}_ablehnung_begruendet CHECK (entscheidung IS DISTINCT FROM 'abgelehnt' OR nullif(btrim(ablehnungsgrund), '') IS NOT NULL)
            )
        SQL);
        DB::statement("COMMENT ON TABLE {$tabelle} IS {$kommentar}");
        Protokoll::fuehren($tabelle);
        Rechte::anfuegen($tabelle);
        Abschluss::spalten($tabelle, self::ENTSCHEIDUNG);
    }

    /**
     * Statusfolge des Geschäftsjahres (10.8): offen ⇄ in Prüfung → abgeschlossen. Ein abgeschlossenes Jahr ändert
     * sich nicht mehr (auch Zeitraum und Bezeichnung nicht), und abschließen geht nur ohne Buchung im Stand „erfasst“:
     * Mit dem Abschluss ist alles festgeschrieben (I19). Neue Umsätze und Buchungen im abgeschlossenen Jahr verhindern
     * die bestehenden Trigger (I12).
     */
    private function statusfolge(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION geschaeftsjahr_status_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF OLD.status = 'abgeschlossen' THEN
                    RAISE EXCEPTION 'Geschäftsjahr % ist abgeschlossen und ändert sich nicht mehr (10.8).', OLD.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                IF NEW.status = 'abgeschlossen' AND OLD.status <> 'in Prüfung' THEN
                    RAISE EXCEPTION 'Abschließen lässt sich nur ein Geschäftsjahr „in Prüfung“ (10.8).' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status = 'abgeschlossen' AND EXISTS (
                    SELECT 1 FROM buchung b WHERE b.geschaeftsjahr_id = NEW.id AND b.status = 'erfasst') THEN
                    RAISE EXCEPTION 'Geschäftsjahr % hat noch nicht festgeschriebene Buchungen (10.8, I19).', NEW.bezeichnung
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER geschaeftsjahr_status_pruefen BEFORE UPDATE OR DELETE ON geschaeftsjahr
                FOR EACH ROW EXECUTE FUNCTION geschaeftsjahr_status_pruefen();
        SQL);
    }
};

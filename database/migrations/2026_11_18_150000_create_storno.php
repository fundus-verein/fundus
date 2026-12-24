<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Storno (Fachkonzept 10.8): Eine festgeschriebene Buchung wird nicht geändert, sondern durch
 * eine Gegenbuchung aufgehoben, die auf sie verweist. Danach wird neu gebucht.
 *
 *   Storno-Buchung  Buchungsart „Storno“, verweist mit storno_von auf die ursprüngliche Buchung,
 *                   Zeilen = die Zeilen der ursprünglichen Buchung mit umgekehrtem Vorzeichen,
 *                   keine eigenen Kontoumsätze (das Geld ist ja wirklich geflossen)
 *   I16             Ein Kontoumsatz gehört zu höchstens einer NICHT STORNIERTEN Buchung. Nach dem
 *                   Storno steht er wieder auf der Klärungsliste und wird neu gebucht; die
 *                   stornierte Buchung behält ihre Verbindung zum Umsatz (Nachvollziehbarkeit).
 *
 * Darum fällt die UNIQUE-Sperre auf buchung_kontoumsatz.kontoumsatz_id weg; an ihre Stelle tritt
 * ein Trigger, der nur die gültigen (nicht stornierten) Zuordnungen zählt. Die Sicht
 * buchung_kontoumsatz_gueltig liefert genau diese Zuordnungen für Klärungsliste und Listen.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE buchung
                DROP CONSTRAINT buchung_buchungsart_check,
                ADD CONSTRAINT buchung_buchungsart_check
                    CHECK (buchungsart IN ('Einnahme/Ausgabe', 'Geldtransfer', 'Verrechnung', 'Storno')),
                -- UNIQUE: Eine Buchung wird höchstens einmal storniert
                ADD COLUMN storno_von bigint UNIQUE REFERENCES buchung (id),
                ADD CONSTRAINT buchung_storno_verweis CHECK ((buchungsart = 'Storno') = (storno_von IS NOT NULL))
        SQL);

        $this->eindeutigeZuordnung();
        $this->summenregeln();
    }

    /**
     * I16 neu: höchstens eine nicht stornierte Buchung je Kontoumsatz. Die Zeilensperre auf dem
     * Umsatz (FOR UPDATE) sorgt dafür, dass zwei gleichzeitige Vorgänge denselben Umsatz nicht
     * beide buchen können; sonst sähe keiner die noch nicht festgeschriebene Zeile des anderen.
     */
    private function eindeutigeZuordnung(): void
    {
        DB::statement('ALTER TABLE buchung_kontoumsatz DROP CONSTRAINT buchung_kontoumsatz_kontoumsatz_id_key');
        // Der Trigger und die Klärungsliste suchen je Umsatz (vorher deckte das die UNIQUE-Sperre ab)
        DB::statement('CREATE INDEX buchung_kontoumsatz_kontoumsatz_id_index ON buchung_kontoumsatz (kontoumsatz_id)');

        DB::statement(<<<'SQL'
            CREATE VIEW buchung_kontoumsatz_gueltig AS
                SELECT bk.buchung_id, bk.kontoumsatz_id
                  FROM buchung_kontoumsatz bk
                 WHERE NOT EXISTS (SELECT 1 FROM buchung s WHERE s.storno_von = bk.buchung_id)
        SQL);
        DB::statement('GRANT SELECT ON buchung_kontoumsatz_gueltig TO '.Rechte::ANWENDUNG);

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION kontoumsatz_einmal_gebucht() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                PERFORM 1 FROM kontoumsatz WHERE id = NEW.kontoumsatz_id FOR UPDATE;
                IF (SELECT count(*) FROM buchung_kontoumsatz_gueltig WHERE kontoumsatz_id = NEW.kontoumsatz_id) > 1 THEN
                    RAISE EXCEPTION 'Der Kontoumsatz ist schon gebucht; erst die andere Buchung verwerfen oder stornieren (I16).'
                        USING ERRCODE = 'unique_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER kontoumsatz_einmal_gebucht
                AFTER INSERT OR UPDATE ON buchung_kontoumsatz
                FOR EACH ROW EXECUTE FUNCTION kontoumsatz_einmal_gebucht();
        SQL);
    }

    /**
     * pruefe_buchung aus create_kontoumsatz_buchung, ergänzt um die Form des Stornos:
     *
     *   Storno  festgeschrieben (spätestens beim COMMIT); kein Kontoumsatz; verweist auf eine
     *           festgeschriebene Buchung, die selbst kein Storno ist; nicht vor ihr datiert; die Zeilen sind genau ihre Zeilen mit
     *           umgekehrtem Vorzeichen (gleiche Kategorie und Sphäre). Die Kategorie muss am
     *           Storno-Datum nicht mehr gelten: Das Storno hebt nur auf, was damals gebucht wurde.
     */
    private function summenregeln(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION pruefe_buchung(p_id bigint) RETURNS void
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                b              record;
                o              record;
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

                IF b.buchungsart = 'Storno' THEN
                    SELECT * INTO o FROM buchung WHERE id = b.storno_von;
                    IF o.status <> 'festgeschrieben' OR o.buchungsart = 'Storno' THEN
                        RAISE EXCEPTION 'Storniert wird nur eine festgeschriebene Buchung, die selbst kein Storno ist (10.8).'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    -- Ein Storno wird sofort festgeschrieben. Sonst ließe es sich verwerfen, und die
                    -- stornierte Buchung lebte neben der Neubuchung wieder auf (I16).
                    IF b.status <> 'festgeschrieben' THEN
                        RAISE EXCEPTION 'Ein Storno wird beim Anlegen festgeschrieben.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF b.buchungsdatum < o.buchungsdatum THEN
                        RAISE EXCEPTION 'Das Storno liegt nicht vor der Buchung, die es aufhebt.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF umsaetze > 0 THEN
                        RAISE EXCEPTION 'Ein Storno hat keine eigenen Kontoumsätze; die Umsätze werden neu gebucht.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF EXISTS (
                        (SELECT -betrag, buchungskategorie_id, sphaere FROM buchungszeile WHERE buchung_id = o.id
                         EXCEPT ALL
                         SELECT betrag, buchungskategorie_id, sphaere FROM buchungszeile WHERE buchung_id = p_id)
                        UNION ALL
                        (SELECT betrag, buchungskategorie_id, sphaere FROM buchungszeile WHERE buchung_id = p_id
                         EXCEPT ALL
                         SELECT -betrag, buchungskategorie_id, sphaere FROM buchungszeile WHERE buchung_id = o.id)
                    ) THEN
                        RAISE EXCEPTION 'Buchung „%“: Die Zeilen eines Stornos sind genau die Zeilen der stornierten Buchung mit umgekehrtem Vorzeichen.', b.buchungstext
                            USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN;
                END IF;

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
        SQL);
    }
};

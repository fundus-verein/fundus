<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eingeordnete Dokumente nachträglich ändern (Fachkonzept 11.7 und 10.6, 24.11.2026, Entscheidungen).
 *
 * Bisher durfte ein Dokument genau einen Beleg haben, auch einen stornierten (UNIQUE dokument_id). Damit ließ sich
 * ein falsch eingeordnetes Dokument nicht neu belegen. Künftig:
 *
 * - **Ein gültiger Beleg je Dokument.** Gültig ist ein Beleg, der weder storniert noch ersetzt ist. Die Bedingung
 *   `beleg_ein_gueltiger_je_dokument` ist eine Ausschlussbedingung mit WHERE; sie lässt sich in einer Transaktion
 *   aufschieben, weil beim Ersetzen der neue Beleg kurz neben dem alten steht (App\Dokumente\Dokumentaenderung
 *   schaltet sie dafür auf DEFERRED und prüft sie danach sofort wieder).
 * - **Ersetzen (beleg.ersetzt_durch).** Nach dem Festschreiben bleibt ein Beleg, wie er ist (I19). Muss sein Inhalt
 *   trotzdem berichtigt werden, wird die Buchung storniert, und zum selben Dokument entsteht ein neuer Beleg mit
 *   neuer Nummer. Der alte bleibt an Buchung und Storno hängen (beide brauchen ihn als Nachweis, I18) und trägt
 *   nur noch den Verweis auf den neuen. Das geht genau einmal und nur, wenn alle seine Buchungen storniert sind.
 *   Danach ändert sich am alten Beleg nur noch Ablageort und „Informationen zum Beleg“, und er belegt keine
 *   weitere Buchung.
 * - **Klasse passend zum Beleg (dokument_klasse_fest mit neuer Klasse).** Bisher stand die Klasse fest, sobald es
 *   einen nicht stornierten Beleg gab. Jetzt darf sie sich in die Klasse ändern, die zur Belegart des gültigen
 *   Belegs gehört; so kann ein Dokument mit seinem neuen Beleg die Klasse wechseln (Quittung → Rechnung). Ist das
 *   Dokument Beleg einer festgeschriebenen Buchung (auch über einen ersetzten Beleg), bleibt es eine Klasse mit
 *   Aufbewahrung als Buchungsbeleg (§ 147 AO): Die Frist darf nicht nachträglich kürzer werden.
 *
 * Statt des eindeutigen Index auf dokument_id deckt die Ausschlussbedingung nur gültige Belege ab. Ein einfacher
 * Index `beleg_dokument_index` ersetzt den alten für die Suche „Beleg zum Dokument“ (Dokumentliste je Zeile) und
 * den Fremdschlüssel; er ist kein neuer, sondern der bisherige ohne Eindeutigkeit.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE beleg ADD COLUMN ersetzt_durch bigint UNIQUE REFERENCES beleg (id);
            ALTER TABLE beleg ADD CONSTRAINT beleg_nicht_sich_selbst CHECK (ersetzt_durch <> id);
            ALTER TABLE beleg DROP CONSTRAINT beleg_dokument_id_key;
            ALTER TABLE beleg ADD CONSTRAINT beleg_ein_gueltiger_je_dokument
                EXCLUDE USING btree (dokument_id WITH =) WHERE (storniert_am IS NULL AND ersetzt_durch IS NULL)
                DEFERRABLE INITIALLY IMMEDIATE;
            CREATE INDEX beleg_dokument_index ON beleg (dokument_id);
        SQL);
        DB::statement('GRANT UPDATE (ersetzt_durch) ON beleg TO '.Rechte::ANWENDUNG);

        DB::unprepared($this->belegSchuetzen(true));
        DB::unprepared($this->verknuepfungSchuetzen(true));
        DB::unprepared(<<<'SQL'
            -- Warum die Klasse eines Dokuments feststeht, oder NULL. p_neu: die gewünschte Klasse; ohne sie gilt jeder
            -- gültige Beleg als Sperre (für die Oberfläche: ausgegrauter Knopf mit Grund).
            CREATE FUNCTION dokument_klasse_fest(p_dokument bigint, p_neu text) RETURNS text
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT CASE
                    WHEN EXISTS (SELECT 1 FROM beleg g JOIN belegart a ON a.schluessel = g.belegart
                                  WHERE g.dokument_id = p_dokument AND g.storniert_am IS NULL AND g.ersetzt_durch IS NULL
                                    AND (p_neu IS NULL OR a.dokumentklasse IS DISTINCT FROM p_neu))
                        THEN 'Zum Dokument gibt es einen Beleg im Kassenbuch.'
                    WHEN p_neu IS NOT NULL
                     AND EXISTS (SELECT 1 FROM beleg g JOIN belegverknuepfung v ON v.beleg_id = g.id JOIN buchung b ON b.id = v.buchung_id
                                  WHERE g.dokument_id = p_dokument AND g.storniert_am IS NULL AND b.status = 'festgeschrieben')
                     AND NOT EXISTS (SELECT 1 FROM dokumentklasse k WHERE k.schluessel = p_neu AND k.aufbewahrungsklasse = 'buchungsbeleg')
                        THEN 'Das Dokument ist Beleg einer festgeschriebenen Buchung und wird als Buchungsbeleg aufbewahrt.'
                    WHEN EXISTS (SELECT 1 FROM dokument d JOIN dokumentbezug b ON b.dokument_id = d.id
                                  WHERE d.id = p_dokument AND d.dokumentklasse = 'beitrittserklaerung')
                        THEN 'Die Beitrittserklärung ist schon einem Partner zugeordnet.'
                    WHEN EXISTS (SELECT 1 FROM kontoauszug WHERE dokument_id = p_dokument)
                        THEN 'Der Kontoauszug ist eingelesen.'
                    WHEN EXISTS (SELECT 1 FROM sepa_mandat WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM formulareingang WHERE mandat_dokument_id = p_dokument)
                        THEN 'Das Dokument ist ein erfasstes SEPA-Mandat.'
                    WHEN EXISTS (SELECT 1 FROM kontoaenderung WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM bestandsbestaetigung WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM bericht_export WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM versammlung_vollmacht WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM inventargegenstand_zustand WHERE leihvertrag_id = p_dokument)
                        THEN 'Fachdaten in Fundus verweisen auf das Dokument.'
                END
            $$;

            CREATE OR REPLACE FUNCTION dokument_klasse_fest(p_dokument bigint) RETURNS text
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$ SELECT dokument_klasse_fest(p_dokument, NULL) $$;

            CREATE OR REPLACE FUNCTION dokument_klasse_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                grund text;
            BEGIN
                IF OLD.dokumentklasse IS NOT NULL AND NEW.dokumentklasse IS DISTINCT FROM OLD.dokumentklasse THEN
                    grund := dokument_klasse_fest(OLD.id, NEW.dokumentklasse);
                    IF grund IS NOT NULL THEN
                        RAISE EXCEPTION 'Die Klasse dieses Dokuments steht fest: %', grund
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION dokument_klasse_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                grund text;
            BEGIN
                IF OLD.dokumentklasse IS NOT NULL AND NEW.dokumentklasse IS DISTINCT FROM OLD.dokumentklasse THEN
                    grund := dokument_klasse_fest(OLD.id);
                    IF grund IS NOT NULL THEN
                        RAISE EXCEPTION 'Die Klasse dieses Dokuments steht fest: %', grund
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE OR REPLACE FUNCTION dokument_klasse_fest(p_dokument bigint) RETURNS text
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT CASE
                    WHEN EXISTS (SELECT 1 FROM beleg WHERE dokument_id = p_dokument AND storniert_am IS NULL)
                        THEN 'Zum Dokument gibt es einen Beleg im Kassenbuch.'
                    WHEN EXISTS (SELECT 1 FROM dokument d JOIN dokumentbezug b ON b.dokument_id = d.id
                                  WHERE d.id = p_dokument AND d.dokumentklasse = 'beitrittserklaerung')
                        THEN 'Die Beitrittserklärung ist schon einem Partner zugeordnet.'
                    WHEN EXISTS (SELECT 1 FROM kontoauszug WHERE dokument_id = p_dokument)
                        THEN 'Der Kontoauszug ist eingelesen.'
                    WHEN EXISTS (SELECT 1 FROM sepa_mandat WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM formulareingang WHERE mandat_dokument_id = p_dokument)
                        THEN 'Das Dokument ist ein erfasstes SEPA-Mandat.'
                    WHEN EXISTS (SELECT 1 FROM kontoaenderung WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM bestandsbestaetigung WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM bericht_export WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM versammlung_vollmacht WHERE dokument_id = p_dokument)
                      OR EXISTS (SELECT 1 FROM inventargegenstand_zustand WHERE leihvertrag_id = p_dokument)
                        THEN 'Fachdaten in Fundus verweisen auf das Dokument.'
                END
            $$;

            DROP FUNCTION dokument_klasse_fest(bigint, text);
        SQL);
        DB::unprepared($this->verknuepfungSchuetzen(false));
        DB::unprepared($this->belegSchuetzen(false));
        DB::unprepared(<<<'SQL'
            DROP INDEX beleg_dokument_index;
            ALTER TABLE beleg DROP CONSTRAINT beleg_ein_gueltiger_je_dokument;
            ALTER TABLE beleg ADD CONSTRAINT beleg_dokument_id_key UNIQUE (dokument_id);
            ALTER TABLE beleg DROP COLUMN ersetzt_durch;
        SQL);
    }

    /**
     * beleg_schuetzen wie in 2027_03_03_100000_eigenbeleg_pdf, mit $ersetzen zusätzlich die Regeln zum Ersetzen
     *
     * @return literal-string
     */
    private function belegSchuetzen(bool $ersetzen): string
    {
        $regeln = $ersetzen ? <<<'SQL'
                -- Ersetzen (10.6, 24.11.2026): genau einmal, sonst ändert sich dabei nichts, nur durch einen
                -- gültigen Beleg zum selben Dokument und nur, wenn jede Buchung des alten Belegs storniert ist
                IF NEW.ersetzt_durch IS DISTINCT FROM OLD.ersetzt_durch THEN
                    IF OLD.ersetzt_durch IS NOT NULL THEN
                        RAISE EXCEPTION 'Beleg % ist schon ersetzt.', OLD.belegnummer
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF (to_jsonb(NEW) - 'ersetzt_durch') <> (to_jsonb(OLD) - 'ersetzt_durch') THEN
                        RAISE EXCEPTION 'Beim Ersetzen ändert sich sonst nichts am Beleg %.', OLD.belegnummer
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NOT EXISTS (SELECT 1 FROM beleg n WHERE n.id = NEW.ersetzt_durch AND n.dokument_id = OLD.dokument_id
                                     AND n.storniert_am IS NULL AND n.ersetzt_durch IS NULL) THEN
                        RAISE EXCEPTION 'Beleg % wird nur durch einen gültigen Beleg zum selben Dokument ersetzt.', OLD.belegnummer
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NOT EXISTS (SELECT 1 FROM belegverknuepfung WHERE beleg_id = OLD.id)
                       OR EXISTS (SELECT 1 FROM belegverknuepfung v JOIN buchung b ON b.id = v.buchung_id
                                   WHERE v.beleg_id = OLD.id
                                     AND (b.status <> 'festgeschrieben'
                                          OR (b.buchungsart <> 'Storno' AND NOT EXISTS (SELECT 1 FROM buchung s WHERE s.storno_von = b.id)))) THEN
                        RAISE EXCEPTION 'Beleg % wird nur ersetzt, wenn alle seine Buchungen storniert sind; sonst wird er berichtigt oder storniert.', OLD.belegnummer
                            USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF OLD.ersetzt_durch IS NOT NULL
                   AND (to_jsonb(NEW) - 'beschreibung' - 'ablageort') <> (to_jsonb(OLD) - 'beschreibung' - 'ablageort') THEN
                    RAISE EXCEPTION 'Beleg % ist ersetzt und ändert sich nicht mehr.', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;

        SQL : '';

        return <<<SQL
            CREATE OR REPLACE FUNCTION beleg_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS \$\$
            DECLARE
                jahr record;
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Belege werden nicht gelöscht; ein irrtümlicher Beleg wird storniert und behält seine Nummer (I20).'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF TG_OP = 'INSERT' THEN
                    SELECT bezeichnung, status INTO jahr FROM geschaeftsjahr WHERE id = NEW.geschaeftsjahr_id;
                    IF jahr.status = 'abgeschlossen' THEN
                        RAISE EXCEPTION 'Geschäftsjahr % ist abgeschlossen (I12).', jahr.bezeichnung
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.bestaetigt_von IS NOT NULL OR NEW.storniert_am IS NOT NULL THEN
                        RAISE EXCEPTION 'Bestätigung und Storno kommen nach dem Anlegen.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;

                -- Nummer, Jahr, Art und Herkunft ändern sich nie
                IF (NEW.id, NEW.geschaeftsjahr_id, NEW.belegnummer, NEW.belegart, NEW.eigenbeleg_begruendung,
                    NEW.ohne_zweitfreigabe, NEW.angelegt_von, NEW.angelegt_am)
                   IS DISTINCT FROM
                   (OLD.id, OLD.geschaeftsjahr_id, OLD.belegnummer, OLD.belegart, OLD.eigenbeleg_begruendung,
                    OLD.ohne_zweitfreigabe, OLD.angelegt_von, OLD.angelegt_am) THEN
                    RAISE EXCEPTION 'Nummer, Geschäftsjahr und Art eines Belegs ändern sich nicht (I20).'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF OLD.storniert_am IS NOT NULL THEN
                    RAISE EXCEPTION 'Beleg % ist storniert und ändert sich nicht mehr.', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;
        {$regeln}
                IF OLD.bestaetigt_von IS NOT NULL AND (NEW.bestaetigt_von, NEW.bestaetigt_am) IS DISTINCT FROM (OLD.bestaetigt_von, OLD.bestaetigt_am) THEN
                    RAISE EXCEPTION 'Der Eigenbeleg ist schon bestätigt.'
                        USING ERRCODE = 'check_violation';
                END IF;

                -- Was eine zweite Person bestätigt hat, bleibt so (I63)
                IF OLD.bestaetigt_von IS NOT NULL
                   AND (NEW.belegdatum, NEW.aussteller, NEW.betrag) IS DISTINCT FROM (OLD.belegdatum, OLD.aussteller, OLD.betrag) THEN
                    RAISE EXCEPTION 'Ein bestätigter Eigenbeleg ändert sich nicht mehr.'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF NEW.storniert_am IS NOT NULL AND EXISTS (SELECT 1 FROM belegverknuepfung WHERE beleg_id = OLD.id) THEN
                    RAISE EXCEPTION 'Beleg % ist noch mit einer Buchung verknüpft; erst die Verknüpfung lösen.', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;

                -- I19: Der Beleg einer festgeschriebenen Buchung bleibt, wie er ist. Nur der
                -- physische Ablageort darf sich ändern (der Ordner zieht um), und ein Eigenbeleg ohne Datei
                -- bekommt einmal sein von Fundus erzeugtes PDF (Systembeleg, 10.6), das nur seine Angaben zeigt.
                IF (NEW.belegdatum, NEW.aussteller, NEW.betrag, NEW.dokument_id, NEW.bestaetigt_von)
                   IS DISTINCT FROM (OLD.belegdatum, OLD.aussteller, OLD.betrag, OLD.dokument_id, OLD.bestaetigt_von)
                   AND NOT (OLD.belegart = 'eigenbeleg' AND OLD.dokument_id IS NULL AND NEW.dokument_id IS NOT NULL
                            AND (NEW.belegdatum, NEW.aussteller, NEW.betrag, NEW.bestaetigt_von)
                                IS NOT DISTINCT FROM (OLD.belegdatum, OLD.aussteller, OLD.betrag, OLD.bestaetigt_von)
                            AND EXISTS (SELECT 1 FROM dokument d WHERE d.id = NEW.dokument_id
                                          AND d.eingangsweg = 'System' AND d.dokumentklasse = 'systembeleg'))
                   AND EXISTS (SELECT 1 FROM belegverknuepfung v JOIN buchung b ON b.id = v.buchung_id
                                WHERE v.beleg_id = OLD.id AND b.status = 'festgeschrieben') THEN
                    RAISE EXCEPTION 'Beleg % gehört zu einer festgeschriebenen Buchung und ändert sich nicht mehr (I19).', OLD.belegnummer
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            \$\$;
        SQL;
    }

    /**
     * belegverknuepfung_schuetzen; mit $ersetzen belegt ein ersetzter Beleg keine weitere Buchung
     *
     * @return literal-string
     */
    private function verknuepfungSchuetzen(bool $ersetzen): string
    {
        $ersetzt = $ersetzen ? <<<'SQL'
                    IF EXISTS (SELECT 1 FROM beleg WHERE id = NEW.beleg_id AND ersetzt_durch IS NOT NULL) THEN
                        RAISE EXCEPTION 'Ein ersetzter Beleg belegt keine weitere Buchung; dafür gibt es den neuen Beleg.'
                            USING ERRCODE = 'check_violation';
                    END IF;
        SQL : '';

        return <<<SQL
            CREATE OR REPLACE FUNCTION belegverknuepfung_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS \$\$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF EXISTS (SELECT 1 FROM beleg WHERE id = NEW.beleg_id AND storniert_am IS NOT NULL) THEN
                        RAISE EXCEPTION 'Ein stornierter Beleg belegt keine Buchung mehr.'
                            USING ERRCODE = 'check_violation';
                    END IF;
        {$ersetzt}
                    RETURN NEW;
                END IF;

                IF EXISTS (SELECT 1 FROM buchung WHERE id = OLD.buchung_id AND status = 'festgeschrieben') THEN
                    RAISE EXCEPTION 'Die Buchung ist festgeschrieben; ihre Belege bleiben (I19).'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN OLD;
            END
            \$\$;
        SQL;
    }
};

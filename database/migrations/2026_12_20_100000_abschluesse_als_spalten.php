<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Einmalige Abschlüsse als Spalten der Haupttabelle statt als 1:1-Folgetabelle (E-37).
 *
 * Neun Tabellen hielten je Hauptzeile höchstens eine Zeile (Primärschlüssel oder UNIQUE auf die
 * Hauptzeile): das Ende eines Vorgangs, das genau einmal geschieht. Sie werden zu Spalten der
 * Haupttabelle, so wie storniert_* am Beleg:
 *
 *   zahlung_aufhebung               → zahlung.aufgehoben_am, aufgehoben_von, aufhebungsgrund
 *   guthaben_aufhebung              → guthaben.aufgehoben_am, aufgehoben_von, aufhebungsgrund
 *   beitragslauf_storno             → beitragslauf.storniert_am, storniert_von, storno_grund
 *   lastschriftposition_ausschluss  → lastschriftposition.ausgeschlossen_am, ausgeschlossen_von, ausschlussgrund
 *   ausbuchung_entscheidung         → ausbuchung.entschieden_am, entschieden_von, entscheidung, entscheidung_bemerkung
 *   antrag_auszahlung_freigabe      → antrag_auszahlung.freigabe_am, freigabe_von, freigabe_ergebnis, freigabe_grund
 *   abstimmung_schluss              → abstimmung.geschlossen_um, geschlossen_von, ja, nein, enthaltung, befangen,
 *                                     beschlussfaehig, angenommen, beschluss_id
 *   antrag_nachweispruefung         → antrag.nachweis_geprueft_von, nachweis_geprueft_am, nachweis_ergebnis,
 *                                     rueckforderung, nachweis_bemerkung
 *   bankverbindung_loeschung        → bankverbindung.geloescht_am, geloescht_von, loeschgrund
 *
 * Verweise darauf zeigen künftig auf die Hauptzeile:
 *   gutschrift.beitragslauf_storno_id      → gutschrift.storno_beitragslauf_id (der stornierte Lauf)
 *   ruecklastschrift.zahlung_aufhebung_id  → ruecklastschrift.zahlung_id (die aufgehobene Zahlung)
 *
 * Sicherheit wie bisher (Abschluss::spalten): Die Spalten lassen sich genau einmal von leer auf einen
 * Wert setzen, danach nie mehr ändern; alles andere an der Zeile bleibt unveränderlich, Löschen ist
 * verboten, die Anwendung darf nur diese Spalten ändern. Ein CHECK verlangt „alle oder keine“. Das
 * Änderungsprotokoll schreibt den Abschluss als UPDATE mit. Die Prüfungen, die bisher beim Anfügen der
 * Folgezeile liefen, laufen jetzt beim Setzen der Spalten (BEFORE UPDATE … WHEN alt leer, neu gesetzt).
 *
 * Die Daten der Folgetabellen werden übernommen, danach werden die Tabellen gelöscht. Ihre Einträge
 * im Änderungsprotokoll bleiben, wie sie sind (E-05).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->funktion();
        $this->zahlung();
        $this->guthaben();
        $this->beitragslauf();
        $this->lastschriftposition();
        $this->ausbuchung();
        $this->antragAuszahlung();
        $this->abstimmung();
        $this->antrag();
        $this->bankverbindung();
        $this->regelnNeu();
        $this->folgetabellenLoeschen();
    }

    /**
     * Allgemeiner Trigger für alle Abschlüsse: Argumente sind die Spalten der Gruppe, die erste ist
     * die Kennspalte (gesetzt = abgeschlossen). Vergleich über jsonb, damit eine Funktion für jede
     * Tabelle reicht.
     */
    private function funktion(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION einmal_setzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_alt    jsonb := to_jsonb(OLD);
                v_neu    jsonb := to_jsonb(NEW);
                v_spalte text;
            BEGIN
                FOR v_spalte IN SELECT jsonb_object_keys(v_neu) LOOP
                    CONTINUE WHEN v_alt -> v_spalte IS NOT DISTINCT FROM v_neu -> v_spalte;
                    IF NOT v_spalte = ANY (TG_ARGV) THEN
                        RAISE EXCEPTION 'UPDATE von %.% ist nicht erlaubt (unveränderlich)', TG_TABLE_NAME, v_spalte
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF jsonb_typeof(v_alt -> TG_ARGV[0]) <> 'null' THEN
                        RAISE EXCEPTION '%: Der Abschluss (%) ist schon gesetzt und bleibt so.', TG_TABLE_NAME, TG_ARGV[0]
                            USING ERRCODE = 'check_violation';
                    END IF;
                END LOOP;
                RETURN NEW;
            END
            $$;
        SQL);
    }

    private function zahlung(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE zahlung
                ADD COLUMN aufgehoben_am   timestamptz,
                ADD COLUMN aufgehoben_von  bigint REFERENCES users (id),
                ADD COLUMN aufhebungsgrund text,
                ADD CONSTRAINT zahlung_aufhebung_vollstaendig CHECK (
                    (aufgehoben_am IS NULL) = (aufgehoben_von IS NULL)
                    AND (aufgehoben_am IS NULL) = (aufhebungsgrund IS NULL)
                    AND (aufhebungsgrund IS NULL OR btrim(aufhebungsgrund) <> ''))
        SQL);
        Abschluss::spalten('zahlung', ['aufgehoben_am', 'aufgehoben_von', 'aufhebungsgrund']);
        DB::update(<<<'SQL'
            UPDATE zahlung z SET aufgehoben_am = a.aufgehoben_am, aufgehoben_von = a.aufgehoben_von, aufhebungsgrund = a.grund
              FROM zahlung_aufhebung a WHERE a.zahlung_id = z.id
        SQL);

        // Die Rücklastschrift zeigt auf die aufgehobene Zahlung statt auf die Aufhebung
        DB::statement('ALTER TABLE ruecklastschrift ADD COLUMN zahlung_id bigint REFERENCES zahlung (id)');
        $this->ohneSperre('ruecklastschrift', fn () => DB::update(
            'UPDATE ruecklastschrift r SET zahlung_id = a.zahlung_id FROM zahlung_aufhebung a WHERE a.id = r.zahlung_aufhebung_id'));
        DB::statement('ALTER TABLE ruecklastschrift ALTER COLUMN zahlung_id SET NOT NULL');
        DB::statement('ALTER TABLE ruecklastschrift DROP COLUMN zahlung_aufhebung_id');
        DB::statement('ALTER TABLE ruecklastschrift ADD CONSTRAINT ruecklastschrift_zahlung_einmal UNIQUE (zahlung_id)');
    }

    private function guthaben(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE guthaben
                ADD COLUMN aufgehoben_am   timestamptz,
                ADD COLUMN aufgehoben_von  bigint REFERENCES users (id),
                ADD COLUMN aufhebungsgrund text,
                ADD CONSTRAINT guthaben_aufhebung_vollstaendig CHECK (
                    (aufgehoben_am IS NULL) = (aufgehoben_von IS NULL)
                    AND (aufgehoben_am IS NULL) = (aufhebungsgrund IS NULL)
                    AND (aufhebungsgrund IS NULL OR btrim(aufhebungsgrund) <> ''))
        SQL);
        Abschluss::spalten('guthaben', ['aufgehoben_am', 'aufgehoben_von', 'aufhebungsgrund']);
        DB::update(<<<'SQL'
            UPDATE guthaben g SET aufgehoben_am = a.aufgehoben_am, aufgehoben_von = a.aufgehoben_von, aufhebungsgrund = a.grund
              FROM guthaben_aufhebung a WHERE a.guthaben_id = g.id
        SQL);

        DB::unprepared(<<<'SQL'
            DROP TRIGGER guthaben_aufhebung_pruefen ON guthaben_aufhebung;
            DROP FUNCTION guthaben_aufhebung_pruefen();

            -- Aufheben nur, solange nichts davon verrechnet ist
            CREATE FUNCTION guthaben_aufhebung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF EXISTS (SELECT FROM zahlung z WHERE z.guthaben_id = NEW.id AND z.aufgehoben_am IS NULL) THEN
                    RAISE EXCEPTION 'Vom Guthaben ist schon etwas verrechnet; zuerst die Verrechnung aufheben.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER guthaben_aufhebung_pruefen
                BEFORE UPDATE OF aufgehoben_am ON guthaben
                FOR EACH ROW WHEN (OLD.aufgehoben_am IS NULL AND NEW.aufgehoben_am IS NOT NULL)
                EXECUTE FUNCTION guthaben_aufhebung_pruefen();
        SQL);
    }

    private function beitragslauf(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE beitragslauf
                ADD COLUMN storniert_am  timestamptz,
                ADD COLUMN storniert_von bigint REFERENCES users (id),
                ADD COLUMN storno_grund  text,
                ADD CONSTRAINT beitragslauf_storno_vollstaendig CHECK (
                    (storniert_am IS NULL) = (storniert_von IS NULL)
                    AND (storniert_am IS NULL) = (storno_grund IS NULL)
                    AND (storno_grund IS NULL OR btrim(storno_grund) <> ''))
        SQL);
        Abschluss::spalten('beitragslauf', ['storniert_am', 'storniert_von', 'storno_grund']);
        DB::update(<<<'SQL'
            UPDATE beitragslauf l SET storniert_am = s.storniert_am, storniert_von = s.storniert_von, storno_grund = s.grund
              FROM beitragslauf_storno s WHERE s.beitragslauf_id = l.id
        SQL);

        // Gutschriften aus einem Storno zeigen auf den stornierten Lauf
        DB::statement('ALTER TABLE gutschrift ADD COLUMN storno_beitragslauf_id bigint REFERENCES beitragslauf (id)');
        $this->ohneSperre('gutschrift', fn () => DB::update(
            'UPDATE gutschrift g SET storno_beitragslauf_id = s.beitragslauf_id FROM beitragslauf_storno s WHERE s.id = g.beitragslauf_storno_id'));
        DB::statement('ALTER TABLE gutschrift DROP CONSTRAINT gutschrift_ein_anlass');
        DB::statement('ALTER TABLE gutschrift DROP COLUMN beitragslauf_storno_id');
        DB::statement('ALTER TABLE gutschrift ADD CONSTRAINT gutschrift_ein_anlass CHECK (storno_beitragslauf_id IS NULL OR beitragskorrektur_id IS NULL)');

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION beitragslauf_einmal_je_jahr() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                -- Gleichzeitige Läufe derselben Beitragsart warten hier aufeinander
                PERFORM pg_advisory_xact_lock(hashtext('beitragslauf'), (NEW.beitragsart_id % 2147483647)::integer);
                IF EXISTS (SELECT FROM beitragslauf l WHERE l.beitragsart_id = NEW.beitragsart_id AND l.beitragsjahr = NEW.beitragsjahr
                            AND l.storniert_am IS NULL) THEN
                    RAISE EXCEPTION 'Für das Beitragsjahr % gibt es schon einen Beitragslauf dieser Beitragsart, der nicht storniert ist.', NEW.beitragsjahr
                        USING ERRCODE = 'unique_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            -- Eine Storno-Gutschrift gehört zu einem stornierten Lauf (früher sicherte das der Fremdschlüssel
            -- auf beitragslauf_storno)
            CREATE FUNCTION gutschrift_storno_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT FROM beitragslauf WHERE id = NEW.storno_beitragslauf_id AND storniert_am IS NOT NULL) THEN
                    RAISE EXCEPTION 'Der Beitragslauf % ist nicht storniert.', NEW.storno_beitragslauf_id USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER gutschrift_storno_pruefen
                BEFORE INSERT ON gutschrift
                FOR EACH ROW WHEN (NEW.storno_beitragslauf_id IS NOT NULL)
                EXECUTE FUNCTION gutschrift_storno_pruefen();
        SQL);
    }

    private function lastschriftposition(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE lastschriftposition
                ADD COLUMN ausgeschlossen_am  timestamptz,
                ADD COLUMN ausgeschlossen_von bigint REFERENCES users (id),
                ADD COLUMN ausschlussgrund    text,
                ADD CONSTRAINT lastschriftposition_ausschluss_vollstaendig CHECK (
                    (ausgeschlossen_am IS NULL) = (ausgeschlossen_von IS NULL)
                    AND (ausgeschlossen_am IS NULL) = (ausschlussgrund IS NULL)
                    AND (ausschlussgrund IS NULL OR btrim(ausschlussgrund) <> ''))
        SQL);
        Abschluss::spalten('lastschriftposition', ['ausgeschlossen_am', 'ausgeschlossen_von', 'ausschlussgrund']);
        DB::update(<<<'SQL'
            UPDATE lastschriftposition p SET ausgeschlossen_am = a.ausgeschlossen_am, ausgeschlossen_von = a.ausgeschlossen_von,
                   ausschlussgrund = a.grund
              FROM lastschriftposition_ausschluss a WHERE a.lastschriftposition_id = p.id
        SQL);

        DB::unprepared(<<<'SQL'
            DROP TRIGGER lastschriftposition_ausschluss_pruefen ON lastschriftposition_ausschluss;
            DROP FUNCTION lastschriftposition_ausschluss_pruefen();

            -- Ausschluss nur aus einem freigegebenen Lauf, der noch nicht eingereicht ist (I46)
            CREATE FUNCTION lastschriftposition_ausschluss_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF lastschriftlauf_status(NEW.lastschriftlauf_id) NOT IN ('freigegeben', 'datei_erzeugt') THEN
                    RAISE EXCEPTION 'Positionen fallen nur vor der Einreichung eines freigegebenen Laufs heraus.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER lastschriftposition_ausschluss_pruefen
                BEFORE UPDATE OF ausgeschlossen_am ON lastschriftposition
                FOR EACH ROW WHEN (OLD.ausgeschlossen_am IS NULL AND NEW.ausgeschlossen_am IS NOT NULL)
                EXECUTE FUNCTION lastschriftposition_ausschluss_pruefen();
        SQL);
    }

    private function ausbuchung(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE ausbuchung
                ADD COLUMN entschieden_am         timestamptz,
                ADD COLUMN entschieden_von        bigint REFERENCES users (id),
                ADD COLUMN entscheidung           text CHECK (entscheidung IN ('freigegeben', 'abgelehnt')),
                ADD COLUMN entscheidung_bemerkung text,
                ADD CONSTRAINT ausbuchung_entscheidung_vollstaendig CHECK (
                    (entschieden_am IS NULL) = (entschieden_von IS NULL)
                    AND (entschieden_am IS NULL) = (entscheidung IS NULL)
                    AND (entscheidung IS NOT NULL OR entscheidung_bemerkung IS NULL)),
                ADD CONSTRAINT ausbuchung_ablehnung_mit_grund CHECK (
                    entscheidung IS DISTINCT FROM 'abgelehnt' OR btrim(coalesce(entscheidung_bemerkung, '')) <> '')
        SQL);
        Abschluss::spalten('ausbuchung', ['entschieden_am', 'entschieden_von', 'entscheidung', 'entscheidung_bemerkung']);
        DB::update(<<<'SQL'
            UPDATE ausbuchung a SET entschieden_am = e.entschieden_am, entschieden_von = e.entschieden_von,
                   entscheidung = e.entscheidung, entscheidung_bemerkung = e.bemerkung
              FROM ausbuchung_entscheidung e WHERE e.ausbuchung_id = a.id
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION ausbuchung_stand(p_ausbuchung bigint) RETURNS text
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT CASE WHEN a.ohne_zweitfreigabe OR a.beschluss_id IS NOT NULL THEN 'wirksam'
                            WHEN a.entscheidung = 'freigegeben' THEN 'wirksam'
                            WHEN a.entscheidung = 'abgelehnt' THEN 'abgelehnt'
                            ELSE 'wartet' END
                  FROM ausbuchung a
                 WHERE a.id = p_ausbuchung
            $$;

            DROP TRIGGER ausbuchung_entscheidung_pruefen ON ausbuchung_entscheidung;
            DROP FUNCTION ausbuchung_entscheidung_pruefen();

            -- Freigabe nur, wo sie nötig ist, und durch eine andere Person (I63)
            CREATE FUNCTION ausbuchung_entscheidung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.ohne_zweitfreigabe OR NEW.beschluss_id IS NOT NULL THEN
                    RAISE EXCEPTION 'Die Ausbuchung % braucht keine Freigabe.', NEW.id USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.entschieden_von = NEW.beantragt_von THEN
                    RAISE EXCEPTION 'Eine Ausbuchung gibt eine andere Person frei als die, die sie beantragt hat (I63).' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER ausbuchung_entscheidung_pruefen
                BEFORE UPDATE OF entschieden_am ON ausbuchung
                FOR EACH ROW WHEN (OLD.entschieden_am IS NULL AND NEW.entschieden_am IS NOT NULL)
                EXECUTE FUNCTION ausbuchung_entscheidung_pruefen();
        SQL);
    }

    private function antragAuszahlung(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE antrag_auszahlung
                ADD COLUMN freigabe_am       timestamptz,
                ADD COLUMN freigabe_von      bigint REFERENCES users (id),
                ADD COLUMN freigabe_ergebnis text CHECK (freigabe_ergebnis IN ('freigegeben', 'abgelehnt')),
                ADD COLUMN freigabe_grund    text,
                ADD CONSTRAINT antrag_auszahlung_freigabe_vollstaendig CHECK (
                    (freigabe_am IS NULL) = (freigabe_von IS NULL)
                    AND (freigabe_am IS NULL) = (freigabe_ergebnis IS NULL)
                    AND (freigabe_ergebnis IS NOT NULL OR freigabe_grund IS NULL)),
                ADD CONSTRAINT antrag_auszahlung_freigabe_begruendet CHECK (
                    freigabe_ergebnis IS DISTINCT FROM 'abgelehnt' OR btrim(coalesce(freigabe_grund, '')) <> '')
        SQL);
        Abschluss::spalten('antrag_auszahlung', ['freigabe_am', 'freigabe_von', 'freigabe_ergebnis', 'freigabe_grund']);
        DB::update(<<<'SQL'
            UPDATE antrag_auszahlung a SET freigabe_am = f.zeitpunkt, freigabe_von = f.durch, freigabe_ergebnis = f.ergebnis, freigabe_grund = f.grund
              FROM antrag_auszahlung_freigabe f WHERE f.auszahlung_id = a.id
        SQL);

        DB::unprepared(<<<'SQL'
            DROP TRIGGER antrag_auszahlung_freigabe_pruefen ON antrag_auszahlung_freigabe;
            DROP FUNCTION pruefe_auszahlung_freigabe();

            -- Vier-Augen (I63): Wer erfasst hat, gibt nicht selbst frei, außer die Freigabe ist abgeschaltet
            CREATE FUNCTION pruefe_auszahlung_freigabe() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.erfasst_von = NEW.freigabe_von AND NOT NEW.ohne_zweitfreigabe THEN
                    RAISE EXCEPTION 'Eine Auszahlung gibt eine andere Person frei als die, die sie erfasst hat.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER antrag_auszahlung_freigabe_pruefen
                BEFORE UPDATE OF freigabe_am ON antrag_auszahlung
                FOR EACH ROW WHEN (OLD.freigabe_am IS NULL AND NEW.freigabe_am IS NOT NULL)
                EXECUTE FUNCTION pruefe_auszahlung_freigabe();

            CREATE OR REPLACE FUNCTION pruefe_antrag_auszahlung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                stand     text;
                bewilligt numeric;
                bisher    numeric;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('antragsstatus'), NEW.antrag_id::int);
                SELECT status INTO stand FROM antragsstatus WHERE antrag_id = NEW.antrag_id ORDER BY id DESC LIMIT 1;
                IF stand IS DISTINCT FROM 'zusage_versandt' AND stand IS DISTINCT FROM 'ausgezahlt' THEN
                    RAISE EXCEPTION 'Auszahlen geht erst nach der Zusage (Stand „%“).', coalesce(stand, 'neu')
                        USING ERRCODE = 'check_violation';
                END IF;
                SELECT betrag INTO bewilligt FROM antrag_entscheidung
                 WHERE antrag_id = NEW.antrag_id AND betrag IS NOT NULL ORDER BY id DESC LIMIT 1;
                SELECT coalesce(sum(a.betrag), 0) INTO bisher FROM antrag_auszahlung a
                 WHERE a.antrag_id = NEW.antrag_id AND a.freigabe_ergebnis IS DISTINCT FROM 'abgelehnt';
                IF bisher + NEW.betrag > coalesce(bewilligt, 0) THEN
                    RAISE EXCEPTION 'Ausgezahlt würde mehr als bewilligt (% € von % €).', bisher + NEW.betrag, coalesce(bewilligt, 0)
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }

    private function abstimmung(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE abstimmung
                ADD COLUMN geschlossen_um  timestamptz,
                ADD COLUMN geschlossen_von bigint  REFERENCES users (id),
                ADD COLUMN ja              integer CHECK (ja >= 0),
                ADD COLUMN nein            integer CHECK (nein >= 0),
                ADD COLUMN enthaltung      integer CHECK (enthaltung >= 0),
                ADD COLUMN befangen        integer CHECK (befangen >= 0),
                ADD COLUMN beschlussfaehig boolean,
                ADD COLUMN angenommen      boolean,
                ADD COLUMN beschluss_id    bigint  UNIQUE REFERENCES beschluss (id),
                ADD CONSTRAINT abstimmung_schluss_vollstaendig CHECK (
                    num_nulls(geschlossen_um, geschlossen_von, ja, nein, enthaltung, befangen, beschlussfaehig, angenommen) IN (0, 8)
                    AND (geschlossen_um IS NOT NULL OR beschluss_id IS NULL)),
                ADD CONSTRAINT abstimmung_angenommen_nur_beschlussfaehig CHECK (beschlussfaehig OR NOT angenommen)
        SQL);
        Abschluss::spalten('abstimmung', ['geschlossen_um', 'geschlossen_von', 'ja', 'nein', 'enthaltung', 'befangen',
            'beschlussfaehig', 'angenommen', 'beschluss_id']);
        DB::update(<<<'SQL'
            UPDATE abstimmung a SET geschlossen_um = s.bestaetigt_um, geschlossen_von = s.bestaetigt_von, ja = s.ja, nein = s.nein,
                   enthaltung = s.enthaltung, befangen = s.befangen, beschlussfaehig = s.beschlussfaehig, angenommen = s.angenommen,
                   beschluss_id = s.beschluss_id
              FROM abstimmung_schluss s WHERE s.abstimmung_id = a.id
        SQL);

        DB::unprepared(<<<'SQL'
            DROP TRIGGER abstimmung_schluss_sperren ON abstimmung_schluss;
            DROP FUNCTION sperre_abstimmung_schluss();

            -- Stimme und Schluss derselben Abstimmung nacheinander (Sperre wie in pruefe_abstimmung_offen)
            CREATE FUNCTION sperre_abstimmung_schluss() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('abstimmung'), NEW.id::int);
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER abstimmung_schluss_sperren
                BEFORE UPDATE OF geschlossen_um ON abstimmung
                FOR EACH ROW WHEN (OLD.geschlossen_um IS NULL AND NEW.geschlossen_um IS NOT NULL)
                EXECUTE FUNCTION sperre_abstimmung_schluss();

            CREATE OR REPLACE FUNCTION pruefe_abstimmung_offen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('abstimmung'), NEW.abstimmung_id::int);
                IF EXISTS (SELECT 1 FROM abstimmung WHERE id = NEW.abstimmung_id AND geschlossen_um IS NOT NULL) THEN
                    RAISE EXCEPTION 'Die Abstimmung ist geschlossen.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_TABLE_NAME = 'abstimmung_stimme' THEN
                    IF EXISTS (SELECT 1 FROM abstimmung_befangenheit WHERE abstimmung_id = NEW.abstimmung_id AND partner_id = NEW.partner_id) THEN
                        RAISE EXCEPTION 'Wer befangen ist, stimmt nicht mit ab.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NOT EXISTS (SELECT 1 FROM konto_partner k JOIN abstimmung a ON a.id = NEW.abstimmung_id
                                    WHERE k.user_id = NEW.abgegeben_von AND k.partner_id = NEW.partner_id AND k.gueltig @> a.eroeffnet_am) THEN
                        RAISE EXCEPTION 'Abstimmen kann nur die stimmberechtigte Person selbst.' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }

    private function antrag(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE antrag
                ADD COLUMN nachweis_geprueft_von bigint        REFERENCES users (id),
                ADD COLUMN nachweis_geprueft_am  date,
                ADD COLUMN nachweis_ergebnis     text          CHECK (nachweis_ergebnis IN ('in_ordnung', 'rueckforderung')),
                ADD COLUMN rueckforderung        numeric(12,2) CHECK (rueckforderung > 0),
                ADD COLUMN nachweis_bemerkung    text,
                ADD CONSTRAINT antrag_nachweispruefung_vollstaendig CHECK (
                    (nachweis_geprueft_von IS NULL) = (nachweis_geprueft_am IS NULL)
                    AND (nachweis_geprueft_von IS NULL) = (nachweis_ergebnis IS NULL)
                    AND (nachweis_ergebnis IS NOT NULL OR nachweis_bemerkung IS NULL)),
                ADD CONSTRAINT antrag_nachweispruefung_rueckforderung CHECK (
                    (nachweis_ergebnis IS NOT DISTINCT FROM 'rueckforderung') = (rueckforderung IS NOT NULL))
        SQL);
        Abschluss::spalten('antrag', ['nachweis_geprueft_von', 'nachweis_geprueft_am', 'nachweis_ergebnis', 'rueckforderung', 'nachweis_bemerkung']);
        DB::update(<<<'SQL'
            UPDATE antrag a SET nachweis_geprueft_von = n.durch, nachweis_geprueft_am = n.geprueft_am, nachweis_ergebnis = n.ergebnis,
                   rueckforderung = n.rueckforderung, nachweis_bemerkung = n.bemerkung
              FROM antrag_nachweispruefung n WHERE n.antrag_id = a.id
        SQL);
    }

    private function bankverbindung(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE bankverbindung
                ADD COLUMN geloescht_am  timestamptz,
                ADD COLUMN geloescht_von bigint REFERENCES users (id),
                ADD COLUMN loeschgrund   text,
                ADD CONSTRAINT bankverbindung_loeschung_vollstaendig CHECK (
                    (geloescht_am IS NULL) = (geloescht_von IS NULL)
                    AND (geloescht_am IS NULL) = (loeschgrund IS NULL)
                    AND (loeschgrund IS NULL OR btrim(loeschgrund) <> ''))
        SQL);
        Abschluss::spalten('bankverbindung', ['geloescht_am', 'geloescht_von', 'loeschgrund']);
        DB::update(<<<'SQL'
            UPDATE bankverbindung b SET geloescht_am = l.geloescht_am, geloescht_von = l.geloescht_von, loeschgrund = l.grund
              FROM bankverbindung_loeschung l WHERE l.bankverbindung_id = b.id
        SQL);
    }

    /** Regeln, die bisher die Folgetabellen gelesen haben: gleicher Inhalt, neue Spalten. */
    private function regelnNeu(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION lastschriftposition_bindet(p_position bigint) RETURNS boolean
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT coalesce(lastschriftlauf_status(p.lastschriftlauf_id), 'erstellt') <> 'verworfen'
                       AND p.ausgeschlossen_am IS NULL
                       AND NOT EXISTS (SELECT FROM zahlung z WHERE z.lastschriftposition_id = p.id AND z.aufgehoben_am IS NOT NULL)
                  FROM lastschriftposition p WHERE p.id = p_position
            $$;

            CREATE OR REPLACE FUNCTION sepa_mandat_letzte_nutzung(p_mandat bigint) RETURNS date
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT nullif(greatest(
                    coalesce((SELECT max(l.faelligkeit) FROM lastschriftposition p JOIN lastschriftlauf l ON l.id = p.lastschriftlauf_id
                               WHERE p.sepa_mandat_id = p_mandat
                                 AND lastschriftlauf_status(l.id) IN ('eingereicht', 'gutgeschrieben', 'abgeschlossen')
                                 AND p.ausgeschlossen_am IS NULL), '-infinity'),
                    coalesce((SELECT m.uebernahme_letzte_nutzung FROM sepa_mandat m WHERE m.id = p_mandat), '-infinity')
                ), '-infinity'::date)
            $$;

            CREATE OR REPLACE FUNCTION kontoumsatz_vergeben(p_umsatz bigint) RETURNS numeric
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT coalesce((SELECT sum(z.betrag) FROM zahlung z WHERE z.kontoumsatz_id = p_umsatz AND z.guthaben_id IS NULL
                                   AND z.aufgehoben_am IS NULL), 0)
                     + coalesce((SELECT sum(g.betrag) FROM guthaben g WHERE g.kontoumsatz_id = p_umsatz AND g.aufgehoben_am IS NULL), 0)
            $$;

            CREATE OR REPLACE FUNCTION guthaben_rest(p_guthaben bigint) RETURNS numeric
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT CASE WHEN g.aufgehoben_am IS NOT NULL THEN 0
                            ELSE g.betrag - coalesce((SELECT sum(z.betrag) FROM zahlung z WHERE z.guthaben_id = g.id
                                                       AND z.aufgehoben_am IS NULL), 0) END
                  FROM guthaben g WHERE g.id = p_guthaben
            $$;

            CREATE OR REPLACE FUNCTION gutschrift_hoechstens_forderung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_offen numeric;
            BEGIN
                -- Je Forderung nacheinander, damit zwei gleichzeitige Gutschriften nicht beide durchgehen
                PERFORM pg_advisory_xact_lock(hashtext('gutschrift'), (NEW.forderung_id % 2147483647)::integer);
                SELECT f.betrag - coalesce((SELECT sum(g.betrag) FROM gutschrift g WHERE g.forderung_id = f.id), 0)
                                - coalesce((SELECT sum(z.betrag) FROM zahlung z WHERE z.forderung_id = f.id AND z.aufgehoben_am IS NULL), 0)
                  INTO v_offen FROM forderung f WHERE f.id = NEW.forderung_id;
                IF NEW.betrag > v_offen THEN
                    RAISE EXCEPTION 'Von der Forderung % sind nur noch % € offen; eine Gutschrift über % € geht nicht. Bezahltes kommt über Zahlung aufheben und Guthaben zurück.',
                        NEW.forderung_id, v_offen, NEW.betrag USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE OR REPLACE FUNCTION ausbuchung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_offen numeric;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('ausbuchung'), (NEW.forderung_id % 2147483647)::integer);
                IF EXISTS (SELECT FROM ausbuchung a WHERE a.forderung_id = NEW.forderung_id AND ausbuchung_stand(a.id) <> 'abgelehnt') THEN
                    RAISE EXCEPTION 'Die Forderung % ist schon ausgebucht oder wartet auf die Freigabe.', NEW.forderung_id USING ERRCODE = 'unique_violation';
                END IF;
                SELECT f.betrag - coalesce((SELECT sum(g.betrag) FROM gutschrift g WHERE g.forderung_id = f.id), 0)
                                - coalesce((SELECT sum(z.betrag) FROM zahlung z WHERE z.forderung_id = f.id AND z.aufgehoben_am IS NULL), 0)
                  INTO v_offen FROM forderung f WHERE f.id = NEW.forderung_id;
                IF NEW.betrag > v_offen THEN
                    RAISE EXCEPTION 'Von der Forderung % sind nur % € offen; ausgebucht werden kann höchstens das.', NEW.forderung_id, v_offen
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE OR REPLACE FUNCTION ruecklastschrift_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT FROM zahlung z WHERE z.id = NEW.zahlung_id AND z.aufgehoben_am IS NOT NULL
                                  AND z.lastschriftposition_id = NEW.lastschriftposition_id) THEN
                    RAISE EXCEPTION 'Die Rücklastschrift hebt die Zahlung ihrer eigenen Position auf.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.kontoumsatz_id IS NOT NULL AND (SELECT betrag FROM kontoumsatz WHERE id = NEW.kontoumsatz_id) >= 0 THEN
                    RAISE EXCEPTION 'Eine Rückbuchung ist eine Abbuchung vom Vereinskonto.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE OR REPLACE FUNCTION zahlung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_umsatz   numeric;
                v_offen    numeric;
                v_guthaben guthaben%ROWTYPE;
            BEGIN
                PERFORM pg_advisory_xact_lock(hashtext('zahlung_forderung'), (NEW.forderung_id % 2147483647)::integer);
                PERFORM pg_advisory_xact_lock(hashtext('zahlung_umsatz'), (NEW.kontoumsatz_id % 2147483647)::integer);
                SELECT betrag INTO v_umsatz FROM kontoumsatz WHERE id = NEW.kontoumsatz_id;
                IF v_umsatz <= 0 THEN
                    RAISE EXCEPTION 'Eine Zahlung kommt aus einem Eingang, nicht aus einer Abbuchung.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.guthaben_id IS NULL THEN
                    IF kontoumsatz_vergeben(NEW.kontoumsatz_id) + NEW.betrag > v_umsatz THEN
                        RAISE EXCEPTION 'Aus dem Umsatz % sind schon % € zugeordnet; % € passen nicht mehr hinein.', NEW.kontoumsatz_id, kontoumsatz_vergeben(NEW.kontoumsatz_id), NEW.betrag
                            USING ERRCODE = 'check_violation';
                    END IF;
                ELSE
                    PERFORM pg_advisory_xact_lock(hashtext('guthaben'), (NEW.guthaben_id % 2147483647)::integer);
                    SELECT * INTO v_guthaben FROM guthaben WHERE id = NEW.guthaben_id;
                    IF v_guthaben.kontoumsatz_id <> NEW.kontoumsatz_id THEN
                        RAISE EXCEPTION 'Eine Verrechnung kommt aus dem Eingang ihres Guthabens.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NOT EXISTS (SELECT FROM forderung f WHERE f.id = NEW.forderung_id AND f.schuldner_partner_id = v_guthaben.partner_id) THEN
                        RAISE EXCEPTION 'Ein Guthaben wird nur mit Forderungen desselben Partners verrechnet.' USING ERRCODE = 'check_violation';
                    END IF;
                    IF NEW.betrag > guthaben_rest(NEW.guthaben_id) THEN
                        RAISE EXCEPTION 'Vom Guthaben % sind nur noch % € übrig.', NEW.guthaben_id, guthaben_rest(NEW.guthaben_id) USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                SELECT f.betrag - coalesce((SELECT sum(g.betrag) FROM gutschrift g WHERE g.forderung_id = f.id), 0)
                              - coalesce((SELECT sum(z.betrag) FROM zahlung z WHERE z.forderung_id = f.id AND z.aufgehoben_am IS NULL), 0)
                  INTO v_offen FROM forderung f WHERE f.id = NEW.forderung_id;
                IF NEW.betrag > v_offen THEN
                    RAISE EXCEPTION 'Die Forderung % ist nur noch über % € offen.', NEW.forderung_id, v_offen USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.lastschriftposition_id IS NOT NULL AND NOT EXISTS (
                    SELECT FROM lastschriftposition p WHERE p.id = NEW.lastschriftposition_id AND p.forderung_id = NEW.forderung_id
                       AND lastschriftposition_bindet(p.id) AND lastschriftlauf_status(p.lastschriftlauf_id) = 'eingereicht') THEN
                    RAISE EXCEPTION 'Lastschriftzahlung nur für eine eingereichte Position derselben Forderung.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);
    }

    /** Die Folgetabellen sind übernommen; ihre Protokolleinträge bleiben (E-05). */
    private function folgetabellenLoeschen(): void
    {
        foreach (['zahlung_aufhebung', 'guthaben_aufhebung', 'beitragslauf_storno', 'lastschriftposition_ausschluss',
            'ausbuchung_entscheidung', 'antrag_auszahlung_freigabe', 'abstimmung_schluss', 'antrag_nachweispruefung',
            'bankverbindung_loeschung'] as $tabelle) {
            DB::statement("DROP TABLE {$tabelle}");
        }
    }

    /**
     * Ein Verweis wird umgehängt (neue Spalte füllen): Dafür weicht die Sperre „unveränderlich“ kurz
     * und kommt gleich danach wieder, in derselben Transaktion der Migration.
     */
    private function ohneSperre(string $tabelle, callable $schritt): void
    {
        $sperre = DB::selectOne(
            "select pg_get_triggerdef(oid) as def from pg_trigger where tgname = 'unveraenderlich' and tgrelid = ?::regclass",
            [$tabelle],
        );
        if ($sperre !== null) {
            DB::statement("DROP TRIGGER unveraenderlich ON {$tabelle}");
        }
        $schritt();
        if ($sperre !== null) {
            DB::statement((string) $sperre->def);
        }
    }
};

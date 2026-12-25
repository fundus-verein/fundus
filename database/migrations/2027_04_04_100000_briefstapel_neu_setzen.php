<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Briefstapel neu setzen und Briefe neu aus der Vorlage fassen (Fachkonzept 11.5; 26.11.2026, Entscheidungen
 * „Beides“, „Alle, Werte künftig mitspeichern“, „Bis zur Post, mit Warnung“, „Auswahl je Brief“, „Freigabe
 * zurücknehmen, neu fassen“; Entscheidung E-51).
 *
 *   nachricht.platzhalterwerte  die Werte der Platzhalter des Zwecks (Betrag, Fälligkeit, Forderungen …), mit denen die
 *                               Nachricht entstand. Damit lässt sie sich später aus einer neuen Vorlagenfassung neu
 *                               setzen. Die allgemeinen Platzhalter (Name, Anrede …) rechnet Fundus dann neu aus.
 *                               Leer bei älteren Nachrichten.
 *   nachricht.eigener_text      die Nachricht entstand aus einem eigenen Text statt aus der Fassung (persönlicher Brief,
 *                               eigener Text je Empfänger einer Aussendung). Leer: unbekannt (ältere Nachrichten).
 *   briefstapel.ersetzt_am, ersetzt_von
 *                               der Stapel gilt nicht mehr: neu gesetzt oder Briefe neu gefasst. Datei und Prüfsumme
 *                               bleiben als Nachweis. Nur vor „zur Post“; danach gibt es weder Druck noch Post mehr.
 *   briefstapel.vorgaenger_id   der ersetzte Stapel, aus dem dieser neu gesetzt wurde
 *   briefstapel_brief           ein Brief kann jetzt in mehreren Stapeln stehen, aber nur in einem gültigen
 *   nachricht_neufassung        Ereignis: ein freigegebener Brief wurde aus einem ersetzten Stapel heraus neu aus der
 *                               Vorlage gefasst; seine Freigabe ist damit zurückgenommen, bis jemand die neue Fassung
 *                               freigibt (freigegeben_am). Die alte Fassung bleibt im Änderungsprotokoll und in der
 *                               Datei des alten Stapels.
 *   umstellcode                 je Brief kann es mehrere Codes geben (ein neuer je Druckdatei); einlösen lässt sich nur
 *                               der neueste, die alten auf ersetzten Ausdrucken gelten nicht mehr.
 *
 * Hart in der Datenbank: Neu fassen nur aus einem ersetzten, nicht zur Post gegebenen Stapel; ein Brief mit offener
 * Neufassung ist nicht freigegeben und kommt in keinen Stapel; sein Inhalt ändert sich nur in der Transaktion, die die
 * Neufassung anlegt (wie bei nachricht_bearbeitung, E-48).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE nachricht
                ADD COLUMN platzhalterwerte jsonb CHECK (jsonb_typeof(platzhalterwerte) = 'object'),
                ADD COLUMN eigener_text     boolean;

            -- Aussendungen wissen es: eigener Text je Empfänger
            -- Die Prüfung aus 2027_03_31 kennt das neue Feld noch nicht und lehnt das Nachtragen ab, sobald es Aussendungen gibt
            DROP TRIGGER nachricht_bearbeiten_pruefen ON nachricht;
            UPDATE nachricht n SET eigener_text = (e.eigener_text IS NOT NULL)
              FROM aussendung_empfaenger e
             WHERE n.aussendung_id = e.aussendung_id AND n.partner_id = e.partner_id;
            CREATE TRIGGER nachricht_bearbeiten_pruefen BEFORE UPDATE ON nachricht
                FOR EACH ROW EXECUTE FUNCTION pruefe_nachricht_bearbeiten();

            ALTER TABLE briefstapel
                ADD COLUMN ersetzt_am    timestamptz,
                ADD COLUMN ersetzt_von   bigint REFERENCES users (id),
                ADD COLUMN vorgaenger_id bigint UNIQUE REFERENCES briefstapel (id),
                ADD CONSTRAINT briefstapel_ersetzt_vollstaendig CHECK ((ersetzt_am IS NULL) = (ersetzt_von IS NULL)),
                ADD CONSTRAINT briefstapel_ersetzt_nicht_nach_post CHECK (ersetzt_am IS NULL OR zur_post_am IS NULL);

            ALTER TABLE briefstapel_brief DROP CONSTRAINT briefstapel_brief_pkey;
            ALTER TABLE briefstapel_brief ADD PRIMARY KEY (nachricht_id, briefstapel_id);

            CREATE TABLE nachricht_neufassung (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                nachricht_id    bigint      NOT NULL REFERENCES nachricht (id),
                briefstapel_id  bigint      NOT NULL REFERENCES briefstapel (id),
                neu_von         bigint      NOT NULL REFERENCES users (id),
                neu_am          timestamptz NOT NULL DEFAULT now(),
                freigegeben_am  timestamptz,
                freigegeben_von bigint      REFERENCES users (id),
                CONSTRAINT nachricht_neufassung_freigabe_vollstaendig CHECK ((freigegeben_am IS NULL) = (freigegeben_von IS NULL))
            );
            COMMENT ON TABLE nachricht_neufassung IS 'Kommunikation: Brief aus einem ersetzten Stapel neu aus der Vorlage gefasst, wartet auf Freigabe';
            CREATE INDEX nachricht_neufassung_nachricht_index ON nachricht_neufassung (nachricht_id);
            CREATE INDEX nachricht_neufassung_briefstapel_index ON nachricht_neufassung (briefstapel_id);

            ALTER TABLE umstellcode DROP CONSTRAINT umstellcode_nachricht_id_key;
            CREATE INDEX umstellcode_nachricht_index ON umstellcode (nachricht_id, id);

            -- Steht der Brief in einem gültigen (nicht ersetzten) Stapel?
            CREATE FUNCTION nachricht_gestapelt(p_nachricht bigint) RETURNS boolean
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT EXISTS (SELECT 1 FROM briefstapel_brief b JOIN briefstapel s ON s.id = b.briefstapel_id
                                WHERE b.nachricht_id = p_nachricht AND s.ersetzt_am IS NULL)
            $$;

            -- Frei zum Versand: ohne Ausgang oder freigegeben, und keine Neufassung wartet auf ihre Freigabe
            CREATE OR REPLACE FUNCTION nachricht_freigegeben(p_nachricht bigint) RETURNS boolean
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT (NOT EXISTS (SELECT 1 FROM nachricht_ausgang a WHERE a.nachricht_id = p_nachricht)
                        OR EXISTS (SELECT 1 FROM nachricht_ausgang a WHERE a.nachricht_id = p_nachricht AND a.entscheidung = 'freigegeben'))
                   AND NOT EXISTS (SELECT 1 FROM nachricht_neufassung f WHERE f.nachricht_id = p_nachricht AND f.freigegeben_am IS NULL)
            $$;

            -- Nur Briefe, bei einer Aussendung nur ihre eigenen, und jeder Brief in höchstens einem gültigen Stapel
            CREATE OR REPLACE FUNCTION pruefe_briefstapel_brief() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM nachricht n JOIN briefstapel s ON s.id = NEW.briefstapel_id
                     WHERE n.id = NEW.nachricht_id AND n.kanal = 'brief'
                       AND n.aussendung_id IS NOT DISTINCT FROM s.aussendung_id) THEN
                    RAISE EXCEPTION 'In einen Briefstapel gehören nur Briefe, bei einer Aussendung nur ihre eigenen.' USING ERRCODE = 'check_violation';
                END IF;
                PERFORM pg_advisory_xact_lock(hashtext('briefstapel_brief'), NEW.nachricht_id::int);
                IF EXISTS (SELECT 1 FROM briefstapel_brief b JOIN briefstapel s ON s.id = b.briefstapel_id
                            WHERE b.nachricht_id = NEW.nachricht_id AND b.briefstapel_id <> NEW.briefstapel_id AND s.ersetzt_am IS NULL) THEN
                    RAISE EXCEPTION 'Der Brief steht schon in einem gültigen Briefstapel.' USING ERRCODE = 'unique_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            -- Ein ersetzter Stapel wird weder gedruckt noch zur Post gegeben
            CREATE FUNCTION pruefe_briefstapel_ersetzt() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF OLD.ersetzt_am IS NOT NULL AND (NEW.gedruckt_am IS DISTINCT FROM OLD.gedruckt_am OR NEW.zur_post_am IS DISTINCT FROM OLD.zur_post_am) THEN
                    RAISE EXCEPTION 'Der Briefstapel ist ersetzt und wird nicht mehr gedruckt oder zur Post gegeben.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER briefstapel_ersetzt_pruefen BEFORE UPDATE ON briefstapel
                FOR EACH ROW EXECUTE FUNCTION pruefe_briefstapel_ersetzt();

            -- Neu setzen nur aus einem ersetzten, gültig gewesenen Vorgänger derselben Herkunft
            CREATE FUNCTION pruefe_briefstapel_vorgaenger() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.vorgaenger_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM briefstapel v WHERE v.id = NEW.vorgaenger_id AND v.ersetzt_am IS NOT NULL AND v.zur_post_am IS NULL
                       AND v.aussendung_id IS NOT DISTINCT FROM NEW.aussendung_id) THEN
                    RAISE EXCEPTION 'Neu gesetzt wird nur aus einem ersetzten, nicht zur Post gegebenen Stapel derselben Briefe.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER briefstapel_vorgaenger_pruefen BEFORE INSERT ON briefstapel
                FOR EACH ROW EXECUTE FUNCTION pruefe_briefstapel_vorgaenger();

            -- Neu fassen nur einen Brief aus einem ersetzten, nicht zur Post gegebenen Stapel, und nie zweimal gleichzeitig
            CREATE FUNCTION pruefe_nachricht_neufassung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM briefstapel_brief b JOIN briefstapel s ON s.id = b.briefstapel_id
                                WHERE b.nachricht_id = NEW.nachricht_id AND b.briefstapel_id = NEW.briefstapel_id
                                  AND s.ersetzt_am IS NOT NULL AND s.zur_post_am IS NULL) THEN
                    RAISE EXCEPTION 'Neu gefasst wird nur ein Brief aus einem ersetzten Stapel, der nicht zur Post ging.' USING ERRCODE = 'check_violation';
                END IF;
                IF nachricht_gestapelt(NEW.nachricht_id) THEN
                    RAISE EXCEPTION 'Der Brief steht in einem gültigen Briefstapel.' USING ERRCODE = 'check_violation';
                END IF;
                IF EXISTS (SELECT 1 FROM nachricht_neufassung f WHERE f.nachricht_id = NEW.nachricht_id AND f.freigegeben_am IS NULL) THEN
                    RAISE EXCEPTION 'Für diesen Brief wartet schon eine Neufassung auf die Freigabe.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER nachricht_neufassung_pruefen BEFORE INSERT ON nachricht_neufassung
                FOR EACH ROW EXECUTE FUNCTION pruefe_nachricht_neufassung();

            -- Inhalt ändert sich nur im Ausgang vor der Entscheidung (E-48) oder in der Transaktion einer Neufassung (E-51).
            -- Bei der Neufassung darf auch die Vorlagenfassung wechseln, aus der der Text kommt.
            CREATE OR REPLACE FUNCTION pruefe_nachricht_bearbeiten() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_erlaubt text[] := ARRAY['betreff', 'inhalt_html', 'inhalt_text', 'inhalt_satz', 'quelltext'];
            BEGIN
                IF to_jsonb(NEW) - v_erlaubt - 'vorlage_fassung_id' - 'eigener_text' IS DISTINCT FROM to_jsonb(OLD) - v_erlaubt - 'vorlage_fassung_id' - 'eigener_text' THEN
                    RAISE EXCEPTION 'An einer Nachricht ändern sich nur Betreff und Inhalt.' USING ERRCODE = 'check_violation';
                END IF;
                PERFORM 1 FROM nachricht_neufassung WHERE nachricht_id = OLD.id AND freigegeben_am IS NULL AND neu_am = now() FOR SHARE;
                IF FOUND THEN
                    RETURN NEW;
                END IF;
                IF NEW.vorlage_fassung_id IS DISTINCT FROM OLD.vorlage_fassung_id OR NEW.eigener_text IS DISTINCT FROM OLD.eigener_text THEN
                    RAISE EXCEPTION 'Die Vorlage einer Nachricht wechselt nur bei der Neufassung.' USING ERRCODE = 'check_violation';
                END IF;
                -- Sperrt gegen eine gleichzeitige Freigabe
                PERFORM 1 FROM nachricht_ausgang WHERE nachricht_id = OLD.id AND entschieden_am IS NULL FOR SHARE;
                IF NOT FOUND THEN
                    RAISE EXCEPTION 'Die Nachricht liegt nicht (mehr) offen im Ausgang und bleibt unverändert.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM nachricht_bearbeitung WHERE nachricht_id = OLD.id AND bearbeitet_am = now()) THEN
                    RAISE EXCEPTION 'Eine Bearbeitung braucht den Vermerk, wer sie vorgenommen hat.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            -- Eingelöst wird nur der neueste Code eines Briefs: ältere stehen auf ersetzten Ausdrucken
            CREATE OR REPLACE FUNCTION pruefe_umstellcode_einloesung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM email_adresse a WHERE a.id = NEW.eingeloest_email_adresse_id AND a.partner_id = NEW.partner_id) THEN
                    RAISE EXCEPTION 'Die E-Mail-Adresse gehört nicht zur Person des Codes.' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.gueltig_bis < current_date THEN
                    RAISE EXCEPTION 'Der Code ist abgelaufen.' USING ERRCODE = 'check_violation';
                END IF;
                IF EXISTS (SELECT 1 FROM umstellcode c WHERE c.nachricht_id = NEW.nachricht_id AND c.id > NEW.id) THEN
                    RAISE EXCEPTION 'Der Code gehört zu einem ersetzten Ausdruck und gilt nicht mehr.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);

        // ersetzt ist eine dritte Abschlussgruppe neben gedruckt und zur Post (E-37)
        DB::statement('DROP TRIGGER einmal_setzen ON briefstapel');
        Abschluss::gruppen('briefstapel', [['gedruckt_am', 'gedruckt_von'], ['zur_post_am', 'zur_post_von', 'porto_cent'], ['ersetzt_am', 'ersetzt_von']]);
        Abschluss::spalten('nachricht_neufassung', ['freigegeben_am', 'freigegeben_von']);

        Protokoll::fuehren('nachricht_neufassung');
        Rechte::anfuegen('nachricht_neufassung');
        DB::statement('GRANT UPDATE (vorlage_fassung_id, eigener_text) ON TABLE fundus.nachricht TO '.Rechte::ANWENDUNG);
        DB::statement('GRANT EXECUTE ON FUNCTION nachricht_gestapelt(bigint) TO '.Rechte::ANWENDUNG);
    }
};

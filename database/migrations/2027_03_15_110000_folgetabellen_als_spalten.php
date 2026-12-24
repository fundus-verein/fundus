<?php

declare(strict_types=1);

use App\Support\Datenbank\Abschluss;
use App\Support\Datenbank\Protokoll;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Sechs weitere 1:1-Folgetabellen werden Spalten der Haupttabelle (E-37, zweite Runde).
 *
 * Seit der ersten Runde (2026_12_20_100000) sind in der Kommunikation und bei den Anträgen wieder
 * Folgetabellen entstanden, die je Hauptzeile höchstens eine Zeile halten:
 *
 *   aussendung_ereignis           → aussendung.entschieden_am, entschieden_von, entscheidung, entscheidungsgrund
 *   nachricht_freigabe            → nachricht_ausgang.entschieden_am, entschieden_von, entscheidung, entscheidungsgrund
 *   nachricht_ausgang_erinnerung  → nachricht_ausgang.erinnert_am
 *   umstellcode_einloesung        → umstellcode.eingeloest_am, eingeloest_email_adresse_id
 *   briefstapel_ereignis          → briefstapel.gedruckt_am, gedruckt_von und zur_post_am, zur_post_von, porto_cent
 *   rueckfrage_zugang             → rueckfrage.zugang_versendet_am, zugang_email, zugang_hash, zugang_gueltig_bis
 *
 * Der Ausgang und der Briefstapel haben zwei Abschlüsse, die nacheinander geschehen (erinnern und
 * entscheiden, drucken und zur Post geben). Dafür gibt es den Trigger einmal_setzen_gruppen: wie
 * einmal_setzen, aber mit mehreren Gruppen, jede mit eigener Kennspalte (Abschluss::gruppen).
 *
 * Die Sicherheit bleibt wie bei den Folgetabellen: jede Gruppe lässt sich genau einmal setzen, alles
 * andere an der Zeile bleibt unveränderlich, Löschen ist verboten, die Anwendung darf nur diese
 * Spalten ändern, und das Änderungsprotokoll schreibt den Abschluss als UPDATE mit (E-05). Die
 * Prüfungen, die bisher beim Anfügen der Folgezeile liefen, sind jetzt CHECKs oder laufen beim
 * Setzen der Spalten. Der Erfassungszeitpunkt der Briefstapel-Ereignisse (zeitpunkt) entfällt als
 * Spalte: die Erfassungszeit steht im Änderungsprotokoll (E-01).
 *
 * dokumentteil bleibt eine eigene Tabelle: ihre Zeile verschwindet mit dem Quellstapel
 * (ON DELETE CASCADE), das kann eine Spalte nicht nachbilden.
 *
 * Die Daten werden übernommen, danach werden die Folgetabellen gelöscht. Ihre Einträge im
 * Änderungsprotokoll bleiben, wie sie sind.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->funktion();
        $this->aussendung();
        $this->nachrichtAusgang();
        $this->umstellcode();
        $this->briefstapel();
        $this->rueckfrage();
    }

    /**
     * Wie einmal_setzen, aber für mehrere Abschlüsse an einer Tabelle: Jedes Argument ist eine Gruppe
     * (Spalten mit Komma getrennt, die erste ist die Kennspalte). Eine Spalte darf sich nur ändern,
     * wenn sie zu einer Gruppe gehört, deren Kennspalte bisher leer war.
     */
    private function funktion(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION einmal_setzen_gruppen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_alt    jsonb := to_jsonb(OLD);
                v_neu    jsonb := to_jsonb(NEW);
                v_spalte text;
                v_gruppe text[];
                v_kenn   text;
            BEGIN
                FOR v_spalte IN SELECT jsonb_object_keys(v_neu) LOOP
                    CONTINUE WHEN v_alt -> v_spalte IS NOT DISTINCT FROM v_neu -> v_spalte;
                    v_kenn := NULL;
                    FOR i IN 0 .. TG_NARGS - 1 LOOP
                        v_gruppe := string_to_array(TG_ARGV[i], ',');
                        IF v_spalte = ANY (v_gruppe) THEN
                            v_kenn := v_gruppe[1];
                        END IF;
                    END LOOP;
                    IF v_kenn IS NULL THEN
                        RAISE EXCEPTION 'UPDATE von %.% ist nicht erlaubt (unveränderlich)', TG_TABLE_NAME, v_spalte
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF jsonb_typeof(v_alt -> v_kenn) <> 'null' THEN
                        RAISE EXCEPTION '%: Der Abschluss (%) ist schon gesetzt und bleibt so.', TG_TABLE_NAME, v_kenn
                            USING ERRCODE = 'check_violation';
                    END IF;
                END LOOP;
                RETURN NEW;
            END
            $$;
        SQL);
    }

    /** Freigabe oder Verwerfen einer Aussendung (Fachkonzept 11.3) */
    private function aussendung(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE aussendung
                ADD COLUMN entschieden_am     timestamptz,
                ADD COLUMN entschieden_von    bigint REFERENCES users (id),
                ADD COLUMN entscheidung       text CHECK (entscheidung IN ('freigegeben', 'verworfen')),
                ADD COLUMN entscheidungsgrund text,
                ADD CONSTRAINT aussendung_entscheidung_vollstaendig CHECK (
                    (entschieden_am IS NULL) = (entschieden_von IS NULL)
                    AND (entschieden_am IS NULL) = (entscheidung IS NULL)
                    AND (entschieden_am IS NOT NULL OR entscheidungsgrund IS NULL)),
                ADD CONSTRAINT aussendung_verworfen_begruendet CHECK (
                    entscheidung IS DISTINCT FROM 'verworfen' OR btrim(coalesce(entscheidungsgrund, '')) <> '')
        SQL);
        Abschluss::spalten('aussendung', ['entschieden_am', 'entschieden_von', 'entscheidung', 'entscheidungsgrund']);
        DB::update(<<<'SQL'
            UPDATE aussendung a SET entschieden_am = e.zeitpunkt, entschieden_von = e.durch, entscheidung = e.ereignis, entscheidungsgrund = e.grund
              FROM aussendung_ereignis e WHERE e.aussendung_id = a.id
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION pruefe_nachricht_aussendung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF NEW.aussendung_id IS NULL THEN
                    RETURN NEW;
                END IF;
                IF NOT EXISTS (SELECT 1 FROM aussendung WHERE id = NEW.aussendung_id AND entscheidung = 'freigegeben') THEN
                    RAISE EXCEPTION 'Nachrichten entstehen erst mit der Freigabe der Aussendung.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM aussendung_empfaenger
                                WHERE aussendung_id = NEW.aussendung_id AND partner_id = NEW.partner_id AND kanal = NEW.kanal) THEN
                    RAISE EXCEPTION 'Der Partner steht nicht mit diesem Kanal in der Empfängerliste.' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM aussendung
                                WHERE id = NEW.aussendung_id AND zweck = NEW.zweck
                                  AND NEW.vorlage_fassung_id = CASE NEW.kanal WHEN 'email' THEN fassung_email_id ELSE fassung_brief_id END) THEN
                    RAISE EXCEPTION 'Zweck und Vorlagenfassung der Nachricht müssen zur Aussendung passen.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            DROP TABLE aussendung_ereignis;
        SQL);
    }

    /** Ausgang (Fachkonzept 11.6): einmal erinnern, einmal entscheiden */
    private function nachrichtAusgang(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE nachricht_ausgang
                ADD COLUMN erinnert_am        timestamptz,
                ADD COLUMN entschieden_am     timestamptz,
                ADD COLUMN entschieden_von    bigint REFERENCES users (id),
                ADD COLUMN entscheidung       text CHECK (entscheidung IN ('freigegeben', 'verworfen')),
                ADD COLUMN entscheidungsgrund text,
                ADD CONSTRAINT nachricht_ausgang_entscheidung_vollstaendig CHECK (
                    (entschieden_am IS NULL) = (entschieden_von IS NULL)
                    AND (entschieden_am IS NULL) = (entscheidung IS NULL)
                    AND (entschieden_am IS NOT NULL OR entscheidungsgrund IS NULL)),
                ADD CONSTRAINT nachricht_ausgang_freigabe_ohne_grund CHECK (
                    entscheidung IS DISTINCT FROM 'freigegeben' OR entscheidungsgrund IS NULL)
        SQL);
        Abschluss::gruppen('nachricht_ausgang', [
            ['erinnert_am'],
            ['entschieden_am', 'entschieden_von', 'entscheidung', 'entscheidungsgrund'],
        ]);
        DB::update(<<<'SQL'
            UPDATE nachricht_ausgang a SET entschieden_am = f.zeitpunkt, entschieden_von = f.durch, entscheidung = f.ereignis, entscheidungsgrund = f.grund
              FROM nachricht_freigabe f WHERE f.nachricht_id = a.nachricht_id
        SQL);
        DB::update('UPDATE nachricht_ausgang a SET erinnert_am = e.erinnert_am FROM nachricht_ausgang_erinnerung e WHERE e.nachricht_id = a.nachricht_id');

        DB::unprepared(<<<'SQL'
            -- Freigegeben ist, was nie im Ausgang lag oder dort freigegeben wurde
            CREATE OR REPLACE FUNCTION nachricht_freigegeben(p_nachricht bigint) RETURNS boolean
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT NOT EXISTS (SELECT 1 FROM nachricht_ausgang a
                                    WHERE a.nachricht_id = p_nachricht AND a.entscheidung IS DISTINCT FROM 'freigegeben')
            $$;

            DROP TABLE nachricht_freigabe;
            DROP FUNCTION pruefe_nachricht_freigabe();
            DROP TABLE nachricht_ausgang_erinnerung;
            DROP FUNCTION pruefe_nachricht_ausgang_erinnerung();

            -- Erinnert wird nur an Unentschiedenes
            CREATE FUNCTION pruefe_nachricht_ausgang_erinnerung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF OLD.entschieden_am IS NOT NULL THEN
                    RAISE EXCEPTION 'Die Nachricht ist schon entschieden.' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER nachricht_ausgang_erinnerung_pruefen BEFORE UPDATE ON nachricht_ausgang
                FOR EACH ROW WHEN (OLD.erinnert_am IS NULL AND NEW.erinnert_am IS NOT NULL)
                EXECUTE FUNCTION pruefe_nachricht_ausgang_erinnerung();
        SQL);
    }

    /** Einlösung des Codes „E-Mail statt Brief“ (Fachkonzept 11.9) */
    private function umstellcode(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE umstellcode
                ADD COLUMN eingeloest_am               timestamptz,
                ADD COLUMN eingeloest_email_adresse_id bigint REFERENCES email_adresse (id),
                ADD CONSTRAINT umstellcode_einloesung_vollstaendig CHECK (
                    (eingeloest_am IS NULL) = (eingeloest_email_adresse_id IS NULL))
        SQL);
        Abschluss::spalten('umstellcode', ['eingeloest_am', 'eingeloest_email_adresse_id']);
        DB::update(<<<'SQL'
            UPDATE umstellcode c SET eingeloest_am = e.zeitpunkt, eingeloest_email_adresse_id = e.email_adresse_id
              FROM umstellcode_einloesung e WHERE e.umstellcode_id = c.id
        SQL);

        DB::unprepared(<<<'SQL'
            DROP TABLE umstellcode_einloesung;
            DROP FUNCTION pruefe_umstellcode_einloesung();

            CREATE FUNCTION pruefe_umstellcode_einloesung() RETURNS trigger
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
                RETURN NEW;
            END
            $$;
            CREATE TRIGGER umstellcode_einloesung_pruefen BEFORE UPDATE ON umstellcode
                FOR EACH ROW WHEN (OLD.eingeloest_am IS NULL AND NEW.eingeloest_am IS NOT NULL)
                EXECUTE FUNCTION pruefe_umstellcode_einloesung();
        SQL);
    }

    /** Briefstapel (Fachkonzept 11.5): gedruckt, danach zur Post gegeben */
    private function briefstapel(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE briefstapel
                ADD COLUMN gedruckt_am  date,
                ADD COLUMN gedruckt_von bigint REFERENCES users (id),
                ADD COLUMN zur_post_am  date,
                ADD COLUMN zur_post_von bigint REFERENCES users (id),
                ADD COLUMN porto_cent   integer CHECK (porto_cent >= 0),
                ADD CONSTRAINT briefstapel_gedruckt_vollstaendig CHECK ((gedruckt_am IS NULL) = (gedruckt_von IS NULL)),
                ADD CONSTRAINT briefstapel_zur_post_vollstaendig CHECK (
                    (zur_post_am IS NULL) = (zur_post_von IS NULL) AND (zur_post_am IS NOT NULL OR porto_cent IS NULL)),
                ADD CONSTRAINT briefstapel_zur_post_nach_druck CHECK (
                    zur_post_am IS NULL OR (gedruckt_am IS NOT NULL AND zur_post_am >= gedruckt_am))
        SQL);
        Abschluss::gruppen('briefstapel', [
            ['gedruckt_am', 'gedruckt_von'],
            ['zur_post_am', 'zur_post_von', 'porto_cent'],
        ]);
        DB::update(<<<'SQL'
            UPDATE briefstapel s SET gedruckt_am = e.am, gedruckt_von = e.durch
              FROM briefstapel_ereignis e WHERE e.briefstapel_id = s.id AND e.ereignis = 'gedruckt'
        SQL);
        DB::update(<<<'SQL'
            UPDATE briefstapel s SET zur_post_am = e.am, zur_post_von = e.durch, porto_cent = e.porto_cent
              FROM briefstapel_ereignis e WHERE e.briefstapel_id = s.id AND e.ereignis = 'zur_post'
        SQL);

        DB::unprepared(<<<'SQL'
            DROP TABLE briefstapel_ereignis;
            DROP FUNCTION pruefe_briefstapel_ereignis();
        SQL);
    }

    /** Antwortlink zur Rückfrage (Fachkonzept 15.1): einmal verschickt */
    private function rueckfrage(): void
    {
        DB::statement(<<<'SQL'
            ALTER TABLE rueckfrage
                ADD COLUMN zugang_versendet_am timestamptz,
                ADD COLUMN zugang_email        text CHECK (btrim(zugang_email) <> '' AND zugang_email = lower(zugang_email)),
                ADD COLUMN zugang_hash         text CHECK (zugang_hash ~ '^[0-9a-f]{64}$'),
                ADD COLUMN zugang_gueltig_bis  timestamptz,
                ADD CONSTRAINT rueckfrage_zugang_hash_key UNIQUE (zugang_hash),
                ADD CONSTRAINT rueckfrage_zugang_vollstaendig CHECK (
                    (zugang_versendet_am IS NULL) = (zugang_email IS NULL)
                    AND (zugang_versendet_am IS NULL) = (zugang_hash IS NULL)
                    AND (zugang_versendet_am IS NULL) = (zugang_gueltig_bis IS NULL)),
                ADD CONSTRAINT rueckfrage_zugang_gueltig_nach_versand CHECK (zugang_gueltig_bis > zugang_versendet_am)
        SQL);
        // Der Hash des Zugangs gehört nicht ins Protokoll (wie bisher bei rueckfrage_zugang); erst danach die Daten übernehmen
        DB::statement('DROP TRIGGER protokoll ON rueckfrage');
        DB::statement('DROP TRIGGER kein_truncate ON rueckfrage');
        Protokoll::fuehren('rueckfrage', 'id', ['zugang_hash']);
        Abschluss::spalten('rueckfrage', ['zugang_versendet_am', 'zugang_email', 'zugang_hash', 'zugang_gueltig_bis']);
        DB::update(<<<'SQL'
            UPDATE rueckfrage r SET zugang_versendet_am = z.versendet_am, zugang_email = z.email, zugang_hash = z.zugang_hash, zugang_gueltig_bis = z.gueltig_bis
              FROM rueckfrage_zugang z WHERE z.rueckfrage_id = r.id
        SQL);
        DB::statement('DROP TABLE rueckfrage_zugang');
    }
};

<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nach der Bewilligung (Fachkonzept 13.4, 13.7): Auszahlung (ggf. in Raten) mit Zweitfreigabe,
 * Verwendungsnachweis, Prüfung und Abschluss.
 *
 *   Zusage versandt → ausgezahlt (Raten offen) → Verwendungsnachweis offen → geprüft → abgeschlossen
 *
 * Fundus überweist nicht: Die Auszahlung selbst geschieht im Online-Banking (13.7 [A]); erfasst wird,
 * was ausgezahlt wurde. Gebucht wird sie wie jede Ausgabe im Kassenbuch.
 *
 * Alles hier ist unveränderlich (Ereignisse). Eine Auszahlung gilt erst mit ihrer Freigabe; eine
 * abgelehnte bleibt als Eintrag stehen und zählt nicht.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->status();
        $this->auszahlung();
        $this->verwendungsnachweis();
    }

    private function status(): void
    {
        DB::statement('ALTER TABLE antragsstatus DROP CONSTRAINT antragsstatus_status_check');
        DB::statement(<<<'SQL'
            ALTER TABLE antragsstatus ADD CONSTRAINT antragsstatus_status_check CHECK (status IN (
                'eingereicht', 'in_vorpruefung', 'unvollstaendig', 'formal_abgelehnt', 'in_beratung', 'rueckfrage_offen',
                'in_abstimmung', 'bewilligt', 'teilbewilligt', 'abgelehnt', 'vertagt', 'zusage_versandt', 'zurueckgezogen',
                'ausgezahlt', 'nachweis_offen', 'nachweis_geprueft', 'abgeschlossen'))
        SQL);

        // ausgezahlt = erste Rate freigegeben; Verwendungsnachweis offen = alles ausgezahlt. Geprüft werden
        // kann auch, wenn der Antragsteller nicht alles abgerufen hat. Zurückziehen geht bis zur ersten Auszahlung.
        foreach ([
            ['zusage_versandt', 'ausgezahlt'], ['zusage_versandt', 'nachweis_offen'], ['ausgezahlt', 'nachweis_offen'],
            ['ausgezahlt', 'nachweis_geprueft'], ['nachweis_offen', 'nachweis_geprueft'], ['nachweis_geprueft', 'abgeschlossen'],
            ['bewilligt', 'zurueckgezogen'], ['teilbewilligt', 'zurueckgezogen'], ['zusage_versandt', 'zurueckgezogen'],
        ] as [$von, $nach]) {
            DB::insert('insert into antragsstatus_uebergang (von, nach) values (?, ?)', [$von, $nach]);
        }
    }

    private function auszahlung(): void
    {
        // ohne_zweitfreigabe: Der Verein hat die Freigabe abgeschaltet (freigabe.auszahlung bzw.
        // freigabe.kleinfoerderung); die erfassende Person gibt selbst frei, gekennzeichnet für die
        // Nachkontrolle (I64).
        DB::statement(<<<'SQL'
            CREATE TABLE antrag_auszahlung (
                id                 bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                antrag_id          bigint        NOT NULL REFERENCES antrag (id),
                betrag             numeric(12,2) NOT NULL CHECK (betrag > 0),
                ausgezahlt_am      date          NOT NULL,
                kommentar          text,
                erfasst_von        bigint        NOT NULL REFERENCES users (id),
                ohne_zweitfreigabe boolean       NOT NULL
            )
        SQL);
        DB::statement('CREATE INDEX antrag_auszahlung_antrag_index ON antrag_auszahlung (antrag_id)');

        // Nur nach der Zusage, und alle nicht abgelehnten Auszahlungen zusammen höchstens der bewilligte
        // Betrag (die letzte Entscheidung mit Betrag). Sperre je Antrag wie beim Status.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_antrag_auszahlung() RETURNS trigger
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
                 WHERE a.antrag_id = NEW.antrag_id
                   AND NOT EXISTS (SELECT 1 FROM antrag_auszahlung_freigabe f WHERE f.auszahlung_id = a.id AND f.ergebnis = 'abgelehnt');
                IF bisher + NEW.betrag > coalesce(bewilligt, 0) THEN
                    RAISE EXCEPTION 'Ausgezahlt würde mehr als bewilligt (% € von % €).', bisher + NEW.betrag, coalesce(bewilligt, 0)
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE antrag_auszahlung_freigabe (
                auszahlung_id bigint      PRIMARY KEY REFERENCES antrag_auszahlung (id),
                ergebnis      text        NOT NULL CHECK (ergebnis IN ('freigegeben', 'abgelehnt')),
                durch         bigint      NOT NULL REFERENCES users (id),
                zeitpunkt     timestamptz NOT NULL DEFAULT now(),
                grund         text,
                CONSTRAINT antrag_auszahlung_freigabe_begruendet CHECK (ergebnis <> 'abgelehnt' OR btrim(coalesce(grund, '')) <> '')
            )
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER antrag_auszahlung_pruefen BEFORE INSERT ON antrag_auszahlung
                FOR EACH ROW EXECUTE FUNCTION pruefe_antrag_auszahlung();

            -- Vier-Augen (I63): Wer erfasst hat, gibt nicht selbst frei, außer die Freigabe ist abgeschaltet
            CREATE FUNCTION pruefe_auszahlung_freigabe() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF EXISTS (SELECT 1 FROM antrag_auszahlung
                            WHERE id = NEW.auszahlung_id AND erfasst_von = NEW.durch AND NOT ohne_zweitfreigabe) THEN
                    RAISE EXCEPTION 'Eine Auszahlung gibt eine andere Person frei als die, die sie erfasst hat.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER antrag_auszahlung_freigabe_pruefen BEFORE INSERT ON antrag_auszahlung_freigabe
                FOR EACH ROW EXECUTE FUNCTION pruefe_auszahlung_freigabe();
        SQL);

        Protokoll::fuehren('antrag_auszahlung');
        Rechte::anfuegen('antrag_auszahlung');
        Protokoll::fuehren('antrag_auszahlung_freigabe', 'auszahlung_id');
        Rechte::anfuegen('antrag_auszahlung_freigabe');
    }

    private function verwendungsnachweis(): void
    {
        // Was der Antragsteller einreicht (Bericht, Belege), mit dem Tag des Eingangs; nachgereicht wird
        // mit einem weiteren Eintrag. Bis zum Portal (15.3) erfasst es die Verwaltung.
        DB::statement(<<<'SQL'
            CREATE TABLE antrag_verwendungsnachweis (
                id             bigint GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                antrag_id      bigint NOT NULL REFERENCES antrag (id),
                eingegangen_am date   NOT NULL,
                inhalt         text   NOT NULL CHECK (btrim(inhalt) <> ''),
                erfasst_von    bigint NOT NULL REFERENCES users (id)
            )
        SQL);
        DB::statement('CREATE INDEX antrag_verwendungsnachweis_antrag_index ON antrag_verwendungsnachweis (antrag_id)');

        // Eine Prüfung je Antrag. Rückforderung mit Betrag; zurückgezahlt und gebucht wird im Kassenbuch.
        DB::statement(<<<'SQL'
            CREATE TABLE antrag_nachweispruefung (
                antrag_id     bigint        PRIMARY KEY REFERENCES antrag (id),
                geprueft_am   date          NOT NULL,
                ergebnis      text          NOT NULL CHECK (ergebnis IN ('in_ordnung', 'rueckforderung')),
                rueckforderung numeric(12,2) CHECK (rueckforderung IS NULL OR rueckforderung > 0),
                bemerkung     text,
                durch         bigint        NOT NULL REFERENCES users (id),
                CONSTRAINT antrag_nachweispruefung_rueckforderung CHECK ((ergebnis = 'rueckforderung') = (rueckforderung IS NOT NULL))
            )
        SQL);

        Protokoll::fuehren('antrag_verwendungsnachweis');
        Rechte::anfuegen('antrag_verwendungsnachweis');
        Protokoll::fuehren('antrag_nachweispruefung', 'antrag_id');
        Rechte::anfuegen('antrag_nachweispruefung');
    }
};

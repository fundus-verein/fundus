<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Storno eines Beitragslaufs und Gutschrift (Fachkonzept 5.4.3, 7.10).
 *
 *   gutschrift          mindert eine Forderung statt sie zu ändern: Betrag und Grund. Die Summe der
 *                       Gutschriften einer Forderung ist nie größer als ihr Betrag (Trigger).
 *   beitragslauf_storno ein ausgeführter Lauf wird als Ganzes storniert, mit Grund, wer, wann.
 *                       Dazu entsteht je Forderung eine Gutschrift über den vollen Betrag.
 *
 * Danach darf für dasselbe Jahr neu gerechnet werden: Die Sperre „ein Lauf je Beitragsart und
 * Jahr“ zählt nur Läufe ohne Storno. Weil eine eindeutige Sperre nicht über zwei Tabellen geht,
 * prüft sie ein Trigger (beitragslauf_einmal_je_jahr), der die Läufe derselben Art sperrt.
 *
 * „Solange ihm keine Zahlung zugeordnet und keine Lastschrift eingereicht ist“ (7.10) prüft der
 * Dienst, sobald es Zuordnungen und Lastschriftläufe gibt; bis dahin kann es beides nicht geben.
 *
 * Alles ist unveränderlich (Trigger unveraenderlich, Rechte nur anfügen) und protokolliert.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE beitragslauf_storno (
                id              bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                beitragslauf_id bigint      NOT NULL UNIQUE REFERENCES beitragslauf (id),
                grund           text        NOT NULL CHECK (btrim(grund) <> ''),
                storniert_von   bigint      NOT NULL REFERENCES users (id),
                storniert_am    timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        // Der Fremdschlüssel auf die Forderung bekommt einen Index: Offener Betrag und Mitgliedskonto
        // lesen die Gutschriften je Forderung.
        DB::statement(<<<'SQL'
            CREATE TABLE gutschrift (
                id                      bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                forderung_id            bigint        NOT NULL REFERENCES forderung (id),
                betrag                  numeric(10,2) NOT NULL CHECK (betrag > 0),
                grund                   text          NOT NULL CHECK (btrim(grund) <> ''),
                beitragslauf_storno_id  bigint        REFERENCES beitragslauf_storno (id),
                erstellt_von            bigint        NOT NULL REFERENCES users (id),
                erstellt_am             timestamptz   NOT NULL DEFAULT now()
            )
        SQL);
        DB::statement('CREATE INDEX gutschrift_forderung_index ON gutschrift (forderung_id)');

        DB::unprepared(<<<'SQL'
            CREATE FUNCTION gutschrift_hoechstens_forderung() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_betrag numeric;
                v_summe  numeric;
            BEGIN
                -- Je Forderung nacheinander, damit zwei gleichzeitige Gutschriften nicht beide durchgehen
                -- (eine Zeilensperre bräuchte das Recht UPDATE, das die Anwendung an der Forderung nicht hat)
                PERFORM pg_advisory_xact_lock(hashtext('gutschrift'), (NEW.forderung_id % 2147483647)::integer);
                SELECT betrag INTO v_betrag FROM forderung WHERE id = NEW.forderung_id;
                SELECT coalesce(sum(betrag), 0) INTO v_summe FROM gutschrift WHERE forderung_id = NEW.forderung_id;
                IF v_summe + NEW.betrag > v_betrag THEN
                    RAISE EXCEPTION 'Gutschriften (% €) wären höher als die Forderung (% €).', v_summe + NEW.betrag, v_betrag
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER gutschrift_hoechstens_forderung
                BEFORE INSERT ON gutschrift
                FOR EACH ROW EXECUTE FUNCTION gutschrift_hoechstens_forderung();
        SQL);

        // Ein Lauf je Beitragsart und Jahr, Stornierte nicht mitgezählt
        DB::statement('ALTER TABLE beitragslauf DROP CONSTRAINT beitragslauf_einmal_je_jahr');
        DB::statement('CREATE INDEX beitragslauf_art_jahr_index ON beitragslauf (beitragsart_id, beitragsjahr)');
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION beitragslauf_einmal_je_jahr() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                -- Gleichzeitige Läufe derselben Beitragsart warten hier aufeinander
                PERFORM pg_advisory_xact_lock(hashtext('beitragslauf'), (NEW.beitragsart_id % 2147483647)::integer);
                IF EXISTS (SELECT FROM beitragslauf l WHERE l.beitragsart_id = NEW.beitragsart_id AND l.beitragsjahr = NEW.beitragsjahr
                            AND NOT EXISTS (SELECT FROM beitragslauf_storno s WHERE s.beitragslauf_id = l.id)) THEN
                    RAISE EXCEPTION 'Für das Beitragsjahr % gibt es schon einen Beitragslauf dieser Beitragsart, der nicht storniert ist.', NEW.beitragsjahr
                        USING ERRCODE = 'unique_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER beitragslauf_einmal_je_jahr
                BEFORE INSERT ON beitragslauf
                FOR EACH ROW EXECUTE FUNCTION beitragslauf_einmal_je_jahr();
        SQL);

        foreach (['beitragslauf_storno', 'gutschrift'] as $tabelle) {
            // TRUNCATE sperrt schon Protokoll::fuehren
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
            Protokoll::fuehren($tabelle);
            Rechte::anfuegen($tabelle);
        }
    }
};

<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * SEPA-Mandat (Fachkonzept 5.4.4, 8.2).
 *
 *   sepa_mandat          Anker, unveränderlich: Mandatsreferenz (eindeutig, nie wiederverwendet,
 *                        I14), Zahlungspflichtiger (= Kontoinhaber), Erteilungsdatum, Art, Weg,
 *                        Fassung des Mandatstexts, Zweck, Übernahmeangaben aus dem Altsystem.
 *                        Nur das Dokument (Scan bzw. Nachweis) darf einmal nachgereicht werden.
 *   sepa_mandat_zustand  mit „gilt ab“: Bankverbindung und Status (aktiv, gesperrt, widerrufen,
 *                        verfallen). Ein Kontowechsel desselben Inhabers ändert die Bankverbindung,
 *                        die Referenz bleibt; ein anderer Inhaber braucht ein neues Mandat (8.2).
 *
 * I5 (aktives Mandat nur mit zur selben Zeit gültiger Bankverbindung) und „Kontoinhaber =
 * Zahlungspflichtiger“ prüft ein aufgeschobener Constraint-Trigger, auch wenn sich die
 * Bankverbindung ändert. Aufgeschoben, weil Fortschreibungen in mehreren Schritten entstehen;
 * der Dienst ruft am Ende App\Lastschrift\Mandatsregeln::jetztPruefen() auf.
 *
 * „Letzte Nutzung“ und „Erst- oder Folgelastschrift“ werden später aus den Lastschriftpositionen
 * abgeleitet (5.4.4); bis dahin gelten bei übernommenen Mandaten die Übernahmeangaben.
 */
return new class extends Migration
{
    public function up(): void
    {
        // SEPA-Zeichensatz für die Mandatsreferenz, höchstens 35 Zeichen
        DB::statement(<<<'SQL'
            CREATE TABLE sepa_mandat (
                id                        bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                mandatsreferenz           text        NOT NULL UNIQUE CHECK (mandatsreferenz ~ '^[A-Za-z0-9+?/:().,'' -]{1,35}$' AND btrim(mandatsreferenz) = mandatsreferenz),
                partner_id                bigint      NOT NULL REFERENCES partner (id),
                erteilt_am                date        NOT NULL,
                mandatsart                text        NOT NULL CHECK (mandatsart IN ('wiederkehrend', 'einmalig')),
                erteilungsweg             text        NOT NULL CHECK (erteilungsweg IN ('papier', 'online')),
                mandatstext_fassung       text        NOT NULL CHECK (btrim(mandatstext_fassung) <> ''),
                zweck                     text        NOT NULL CHECK (zweck IN ('beitrag', 'dauerspende', 'sonstige')),
                dokument_id               bigint      REFERENCES dokument (id),
                -- nur bei Übernahme aus dem Altsystem (6.5): bereits genutzt und letzte Nutzung
                uebernahme_genutzt        boolean,
                uebernahme_letzte_nutzung date,
                angelegt_am               timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT sepa_mandat_uebernahme CHECK (uebernahme_letzte_nutzung IS NULL OR uebernahme_genutzt)
            )
        SQL);
        DB::statement('CREATE SEQUENCE mandatsreferenz_seq');

        DB::statement(<<<'SQL'
            CREATE TABLE sepa_mandat_zustand (
                id                bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                sepa_mandat_id    bigint    NOT NULL REFERENCES sepa_mandat (id),
                gueltig           daterange NOT NULL,
                bankverbindung_id bigint    NOT NULL REFERENCES bankverbindung (id),
                status            text      NOT NULL CHECK (status IN ('aktiv', 'gesperrt', 'widerrufen', 'verfallen')),
                grund             text,
                -- Sperre und Widerruf immer mit Grund (z. B. Rücklastschrift „Konto erloschen“, Schreiben vom …)
                CONSTRAINT sepa_mandat_zustand_grund CHECK (status IN ('aktiv', 'verfallen') OR nullif(btrim(grund), '') IS NOT NULL),
                CONSTRAINT sepa_mandat_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT sepa_mandat_zustand_ohne_ueberschneidung UNIQUE (sepa_mandat_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        $this->schutz();
        $this->bankverbindungPruefen();

        foreach (['sepa_mandat', 'sepa_mandat_zustand'] as $tabelle) {
            Protokoll::fuehren($tabelle);
        }
        Rechte::anfuegen('sepa_mandat');
        // Nur das Dokument darf nachgereicht werden (Trigger sepa_mandat_schuetzen)
        DB::statement('GRANT UPDATE (dokument_id) ON sepa_mandat TO '.Rechte::ANWENDUNG);
        Rechte::schreiben('sepa_mandat_zustand');
        DB::statement('GRANT USAGE, SELECT ON SEQUENCE mandatsreferenz_seq TO '.Rechte::ANWENDUNG);
    }

    /** Der Anker ändert sich nie; das Dokument kommt höchstens einmal dazu. */
    private function schutz(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION sepa_mandat_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF (to_jsonb(NEW) - 'dokument_id') IS DISTINCT FROM (to_jsonb(OLD) - 'dokument_id')
                   OR (OLD.dokument_id IS NOT NULL AND NEW.dokument_id IS DISTINCT FROM OLD.dokument_id) THEN
                    RAISE EXCEPTION 'Ein SEPA-Mandat ändert sich nie (Referenz %). Ein anderer Kontoinhaber braucht ein neues Mandat; nur der Scan darf einmal nachgereicht werden.', OLD.mandatsreferenz
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER sepa_mandat_schuetzen
                BEFORE UPDATE ON sepa_mandat
                FOR EACH ROW EXECUTE FUNCTION sepa_mandat_schuetzen();
        SQL);
    }

    /**
     * I5 und „Kontoinhaber = Zahlungspflichtiger“ je Mandat. Ausgelöst von Änderungen am
     * Mandatszustand und an den Zuständen der Bankverbindung, die ein Mandat nutzt.
     */
    private function bankverbindungPruefen(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_sepa_mandat(p_mandat bigint) RETURNS void
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                m   sepa_mandat;
                z   sepa_mandat_zustand;
            BEGIN
                SELECT * INTO m FROM sepa_mandat WHERE id = p_mandat;
                FOR z IN SELECT * FROM sepa_mandat_zustand WHERE sepa_mandat_id = p_mandat LOOP
                    IF lower(z.gueltig) < m.erteilt_am THEN
                        RAISE EXCEPTION 'Mandat %: Ein Zustand beginnt vor der Erteilung am %.', m.mandatsreferenz, to_char(m.erteilt_am, 'DD.MM.YYYY')
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF (SELECT partner_id FROM bankverbindung WHERE id = z.bankverbindung_id) <> m.partner_id THEN
                        RAISE EXCEPTION 'Mandat %: Die Bankverbindung gehört nicht dem Zahlungspflichtigen. Ein anderer Kontoinhaber braucht ein neues Mandat (Fachkonzept 8.2).', m.mandatsreferenz
                            USING ERRCODE = 'check_violation';
                    END IF;
                    IF z.status = 'aktiv' AND NOT coalesce(
                        (SELECT range_agg(b.gueltig) FROM bankverbindung_zustand b WHERE b.bankverbindung_id = z.bankverbindung_id) @> z.gueltig, false) THEN
                        RAISE EXCEPTION 'Mandat %: Ein aktives Mandat braucht für den ganzen Zeitraum eine gültige Bankverbindung (I5).', m.mandatsreferenz
                            USING ERRCODE = 'check_violation';
                    END IF;
                END LOOP;
            END
            $$;

            CREATE FUNCTION sepa_mandat_bankverbindung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_mandat bigint;
            BEGIN
                IF TG_TABLE_NAME = 'sepa_mandat_zustand' THEN
                    IF TG_OP <> 'DELETE' THEN
                        PERFORM pruefe_sepa_mandat(NEW.sepa_mandat_id);
                    END IF;
                ELSE
                    -- Bankverbindung geändert oder beendet: alle Mandate prüfen, die sie nutzen
                    FOR v_mandat IN SELECT DISTINCT sepa_mandat_id FROM sepa_mandat_zustand
                                     WHERE bankverbindung_id = coalesce(NEW.bankverbindung_id, OLD.bankverbindung_id) LOOP
                        PERFORM pruefe_sepa_mandat(v_mandat);
                    END LOOP;
                END IF;
                RETURN NULL;
            END
            $$;

            CREATE CONSTRAINT TRIGGER sepa_mandat_bankverbindung_pruefen
                AFTER INSERT OR UPDATE ON sepa_mandat_zustand
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION sepa_mandat_bankverbindung_pruefen();
            CREATE CONSTRAINT TRIGGER sepa_mandat_bankverbindung_pruefen
                AFTER INSERT OR UPDATE OR DELETE ON bankverbindung_zustand
                DEFERRABLE INITIALLY DEFERRED
                FOR EACH ROW EXECUTE FUNCTION sepa_mandat_bankverbindung_pruefen();
        SQL);
    }
};

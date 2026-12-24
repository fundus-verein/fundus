<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Rücklagen nach § 62 AO (Fachkonzept 5.4, 10.9, 10.10). Eine Rücklage ist kein Geldkonto, sondern die Zweckbindung
 * eines Teils des Vermögens (Anhang 23: „Rücklagen als Zweckbindung, nicht als Konto“). Ihr Stand ist immer die Summe
 * ihrer Bewegungen (abgeleitet, nie gespeichert).
 *
 *   ruecklage (+ _zustand)  Anker: Art (Zweckrücklage § 62 Abs. 1 Nr. 1, Wiederbeschaffung Nr. 2, freie Rücklage Nr. 3),
 *                           unveränderlich, weil die Art bestimmt, nach welcher Vorschrift die Mittel gebunden sind.
 *                           Zustand: Bezeichnung, Zweck, Projekt, Beschluss, bei Zweckrücklagen „Verwendung geplant bis“
 *                           (das Finanzamt verlangt eine konkrete Zeitvorstellung, AEAO zu § 62 Nr. 4).
 *   ruecklagenbewegung      Ereignis, nur anfügen: Eröffnung (Stand aus der Zeit vor Fundus, 10.8), Bildung, Auflösung
 *                           wegen Verwendung oder wegen Wegfall des Zwecks, Storno einer falsch erfassten Bewegung.
 *                           Stichtag = Tag, an dem die Bindung wirkt; sein Geschäftsjahr ist das Jahr, aus dessen
 *                           Mitteln gebildet wird (Rücklagenspiegel, Mittelverwendungsrechnung, Höchstbetrag freie
 *                           Rücklage).
 *
 * Integrität in der Datenbank: Vorzeichen passend zur Art, Bildung mit Beschluss (Vorstandsentscheidung, 10.9),
 * Auflösung wegen Wegfall mit Beschluss, Eröffnung mit Beschluss oder Nachweis, Storno je Bewegung höchstens einmal
 * und mit dem umgekehrten Betrag, kein Stand unter 0 an keinem Tag.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->tabellen();
        $this->pruefungen();
        $this->rechte();
    }

    private function tabellen(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE ruecklage (
                id          bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                art         text        NOT NULL CHECK (art IN ('zweck', 'wiederbeschaffung', 'frei')),
                angelegt_am timestamptz NOT NULL DEFAULT now()
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE ruecklage_zustand (
                id             bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                ruecklage_id   bigint    NOT NULL REFERENCES ruecklage (id),
                gueltig        daterange NOT NULL,
                bezeichnung    text      NOT NULL CHECK (btrim(bezeichnung) <> ''),
                zweck          text      NOT NULL CHECK (btrim(zweck) <> ''),
                projekt_id     bigint    REFERENCES projekt (id),
                beschluss_id   bigint    REFERENCES beschluss (id),
                verwendung_bis date,
                CONSTRAINT ruecklage_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT ruecklage_zustand_ohne_ueberschneidung UNIQUE (ruecklage_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        DB::statement(<<<'SQL'
            CREATE TABLE ruecklagenbewegung (
                id            bigint        GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                ruecklage_id  bigint        NOT NULL REFERENCES ruecklage (id),
                art           text          NOT NULL CHECK (art IN ('eroeffnung', 'bildung', 'aufloesung_verwendung', 'aufloesung_wegfall', 'storno')),
                stichtag      date          NOT NULL,
                betrag        numeric(12,2) NOT NULL CHECK (betrag <> 0),
                beschluss_id  bigint        REFERENCES beschluss (id),
                begruendung   text,
                storno_von    bigint        UNIQUE REFERENCES ruecklagenbewegung (id),
                erfasst_von   bigint        REFERENCES users (id),
                erfasst_am    timestamptz   NOT NULL DEFAULT now(),
                CONSTRAINT ruecklagenbewegung_vorzeichen CHECK (
                    art = 'storno' OR (art IN ('eroeffnung', 'bildung')) = (betrag > 0)),
                CONSTRAINT ruecklagenbewegung_storno_mit_bezug CHECK ((art = 'storno') = (storno_von IS NOT NULL)),
                CONSTRAINT ruecklagenbewegung_bildung_mit_beschluss CHECK (
                    art NOT IN ('bildung', 'aufloesung_wegfall') OR beschluss_id IS NOT NULL),
                CONSTRAINT ruecklagenbewegung_eroeffnung_mit_nachweis CHECK (
                    art <> 'eroeffnung' OR beschluss_id IS NOT NULL OR btrim(coalesce(begruendung, '')) <> ''),
                CONSTRAINT ruecklagenbewegung_storno_mit_grund CHECK (
                    art <> 'storno' OR btrim(coalesce(begruendung, '')) <> '')
            )
        SQL);
        // Integrität und jede Auswertung lesen die Bewegungen je Rücklage
        DB::statement('CREATE INDEX ruecklagenbewegung_ruecklage_index ON ruecklagenbewegung (ruecklage_id, stichtag)');

        Protokoll::fuehren('ruecklage');
        Protokoll::fuehren('ruecklage_zustand');
        Protokoll::fuehren('ruecklagenbewegung');
        Rechte::anfuegen('ruecklage', 'ruecklagenbewegung');
        Rechte::schreiben('ruecklage_zustand');
    }

    private function pruefungen(): void
    {
        DB::unprepared(<<<'SQL'
            -- Stand einer Rücklage am Ende eines Tages (Summe der Bewegungen bis einschließlich Stichtag)
            CREATE FUNCTION ruecklage_stand(p_ruecklage bigint, p_stichtag date) RETURNS numeric
            LANGUAGE sql STABLE
            SET search_path = fundus, public
            AS $$
                SELECT coalesce(sum(betrag), 0) FROM ruecklagenbewegung
                 WHERE ruecklage_id = p_ruecklage AND stichtag <= p_stichtag
            $$;

            CREATE FUNCTION ruecklagenbewegung_pruefen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            DECLARE
                v_alt ruecklagenbewegung%ROWTYPE;
                v_tiefster numeric;
            BEGIN
                -- Je Rücklage nacheinander, damit zwei gleichzeitige Auflösungen den Stand nicht gemeinsam unter 0 drücken
                PERFORM pg_advisory_xact_lock(hashtext('ruecklagenbewegung'), (NEW.ruecklage_id % 2147483647)::integer);

                IF NEW.art = 'storno' THEN
                    SELECT * INTO v_alt FROM ruecklagenbewegung WHERE id = NEW.storno_von;
                    IF v_alt.ruecklage_id <> NEW.ruecklage_id OR v_alt.art = 'storno' OR NEW.betrag <> -v_alt.betrag OR NEW.stichtag <> v_alt.stichtag THEN
                        RAISE EXCEPTION 'Ein Storno hebt genau eine Bewegung derselben Rücklage auf: gleicher Stichtag, umgekehrter Betrag.'
                            USING ERRCODE = 'check_violation';
                    END IF;
                END IF;

                -- Kein Tag mit negativem Stand: laufende Summe ab dem Stichtag der neuen Bewegung
                SELECT min(laufend) INTO v_tiefster FROM (
                    SELECT sum(betrag) OVER (ORDER BY stichtag) AS laufend, stichtag
                      FROM (SELECT stichtag, betrag FROM ruecklagenbewegung WHERE ruecklage_id = NEW.ruecklage_id
                            UNION ALL SELECT NEW.stichtag, NEW.betrag) b
                ) s WHERE stichtag >= NEW.stichtag;
                IF v_tiefster < 0 THEN
                    RAISE EXCEPTION 'Die Rücklage hätte einen negativen Stand (% €). Aufgelöst werden kann höchstens, was gebunden ist.', v_tiefster
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER ruecklagenbewegung_pruefen
                BEFORE INSERT ON ruecklagenbewegung
                FOR EACH ROW EXECUTE FUNCTION ruecklagenbewegung_pruefen();
        SQL);

        DB::statement('GRANT EXECUTE ON FUNCTION ruecklage_stand(bigint, date) TO '.Rechte::ANWENDUNG);

        // Anker und Bewegungen sind Ereignisse: nie ändern, nie löschen (G5); Korrektur nur als Storno
        foreach (['ruecklage', 'ruecklagenbewegung'] as $tabelle) {
            DB::statement("CREATE TRIGGER unveraenderlich BEFORE UPDATE OR DELETE ON {$tabelle} FOR EACH ROW EXECUTE FUNCTION unveraenderlich()");
        }
    }

    private function rechte(): void
    {
        // Rücklagen bildet der Vorstand per Beschluss; erfassen tun Vorsitz, Stellvertretung und Kasse (wie Projekte, 4.3)
        DB::insert(<<<'SQL'
            INSERT INTO recht (schluessel, bezeichnung, art, fachdaten, bereich, kapitel, reihenfolge)
            SELECT 'ruecklagen_pflegen', 'Rücklagen bilden und auflösen', 'schreiben', true,
                   'Finanzen', '4.3, 10.9', max(reihenfolge) + 1
              FROM recht
        SQL);
        foreach (['vorsitz', 'stellv_vorsitz', 'kasse'] as $rolle) {
            DB::insert(
                "insert into rollenrecht (rolle, recht, gueltig) values (?, 'ruecklagen_pflegen', daterange(null, null))",
                [$rolle],
            );
        }
    }
};

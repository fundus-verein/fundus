<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Entscheidungsdatenbank (Fachkonzept 12.4, 5.4.6): baut auf `beschluss` aus 2026_11_22_100000 auf.
 *
 *   beschluss (+ Spalten)   was beim Beschluss feststeht und sich nie ändert: Dauerwirkung, ab wann und
 *                           bis wann die Regelung gelten soll, finanzielle Wirkung
 *   beschluss_zustand       Stand mit Verlauf: gültig, erledigt (umgesetzt), aufgehoben (durch einen
 *                           späteren Beschluss geändert oder aufgehoben)
 *   beschlussverweis        Beschlusskette: der neue Beschluss ändert, hebt auf, ergänzt oder setzt um
 *   beschluss_schlagwort    Schlagworte für die Suche, nachträglich pflegbar
 *
 * „Ein Beschluss wird nie geändert, sondern durch einen neuen ersetzt“ (12.4): Wortlaut und die neuen
 * Spalten bleiben unveränderlich (die Anwendung darf `beschluss` weiterhin nur anfügen). Was sich ändert,
 * ist nur der Stand, und der folgt aus neuen Beschlüssen oder dem Erledigungsvermerk.
 *
 * „Gültige Regelungen heute“: Dauerwirkung, Regelungszeitraum enthält den Tag, Stand an dem Tag „gültig“.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->beschlussErgaenzen();
        $this->zustand();
        $this->verweis();
        $this->schlagwort();
    }

    private function beschlussErgaenzen(): void
    {
        //   dauerwirkung   Regelung, die über den Tag hinaus gilt (Erstattungsregeln, Zuständigkeiten)
        //   regelung_ab/_bis  Zeitraum der Regelung, halboffen; nur mit Dauerwirkung. „gilt ab 01.01.2027“
        //   betrag, haushaltsposten  finanzielle Wirkung (12.4), z. B. 1.500 €, „Projektförderung“
        DB::statement(<<<'SQL'
            ALTER TABLE beschluss
                ADD COLUMN dauerwirkung    boolean       NOT NULL DEFAULT false,
                ADD COLUMN regelung_ab     date,
                ADD COLUMN regelung_bis    date,
                ADD COLUMN betrag          numeric(12,2) CHECK (betrag IS NULL OR betrag >= 0),
                ADD COLUMN haushaltsposten text,
                ADD CONSTRAINT beschluss_regelung_nur_mit_dauerwirkung
                    CHECK (dauerwirkung = (regelung_ab IS NOT NULL) AND (regelung_bis IS NULL OR dauerwirkung)),
                ADD CONSTRAINT beschluss_regelung_zeitraum CHECK (regelung_bis IS NULL OR regelung_bis > regelung_ab)
        SQL);
    }

    private function zustand(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE beschluss_zustand (
                id           bigint    GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                beschluss_id bigint    NOT NULL REFERENCES beschluss (id),
                gueltig      daterange NOT NULL,
                status       text      NOT NULL CHECK (status IN ('gueltig', 'erledigt', 'aufgehoben')),
                vermerk      text,
                CONSTRAINT beschluss_zustand_mit_beginn CHECK (NOT lower_inf(gueltig) AND NOT isempty(gueltig)),
                CONSTRAINT beschluss_zustand_ohne_ueberschneidung UNIQUE (beschluss_id, gueltig WITHOUT OVERLAPS)
            )
        SQL);

        // Schon erfasste Beschlüsse (Wahlen) gelten ab ihrem Datum
        DB::statement(<<<'SQL'
            INSERT INTO beschluss_zustand (beschluss_id, gueltig, status)
            SELECT id, daterange(gefasst_am, null), 'gueltig' FROM beschluss
        SQL);

        Protokoll::fuehren('beschluss_zustand');
        Rechte::schreiben('beschluss_zustand');
    }

    private function verweis(): void
    {
        // Der neue Beschluss (beschluss_id) verweist auf einen früheren (bezug_id). Unveränderlich wie der
        // Beschluss selbst: Rechte nur anfügen.
        DB::statement(<<<'SQL'
            CREATE TABLE beschlussverweis (
                id           bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                beschluss_id bigint      NOT NULL REFERENCES beschluss (id),
                bezug_id     bigint      NOT NULL REFERENCES beschluss (id),
                art          text        NOT NULL CHECK (art IN ('aendert', 'hebt_auf', 'ergaenzt', 'setzt_um')),
                angelegt_am  timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT beschlussverweis_nicht_auf_sich CHECK (beschluss_id <> bezug_id),
                CONSTRAINT beschlussverweis_eindeutig UNIQUE (beschluss_id, bezug_id)
            )
        SQL);
        // Index für die Rückrichtung „wurde geändert durch“ (Kette in der Ansicht); beschluss_id deckt das UNIQUE
        DB::statement('CREATE INDEX beschlussverweis_bezug_index ON beschlussverweis (bezug_id)');

        // Ein Beschluss kann nur auf einen verweisen, der nicht später gefasst wurde
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION pruefe_beschlussverweis() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF (SELECT gefasst_am FROM beschluss WHERE id = NEW.bezug_id)
                     > (SELECT gefasst_am FROM beschluss WHERE id = NEW.beschluss_id) THEN
                    RAISE EXCEPTION 'Ein Beschluss kann nur auf einen früher oder am selben Tag gefassten Beschluss verweisen.'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER beschlussverweis_pruefen BEFORE INSERT ON beschlussverweis
                FOR EACH ROW EXECUTE FUNCTION pruefe_beschlussverweis();
        SQL);

        Protokoll::fuehren('beschlussverweis');
        Rechte::anfuegen('beschlussverweis');
    }

    private function schlagwort(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE beschluss_schlagwort (
                beschluss_id bigint NOT NULL REFERENCES beschluss (id),
                schlagwort   text   NOT NULL CHECK (btrim(schlagwort) <> '' AND schlagwort = btrim(schlagwort)),
                PRIMARY KEY (beschluss_id, schlagwort)
            )
        SQL);

        Protokoll::fuehren('beschluss_schlagwort', 'beschluss_id');
        Rechte::schreiben('beschluss_schlagwort');
    }
};

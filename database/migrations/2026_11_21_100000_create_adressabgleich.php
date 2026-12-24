<?php

declare(strict_types=1);

use App\Support\Datenbank\Protokoll;
use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Massenabgleich der Anschriften mit dem Adressdienst (Fachkonzept 18.7 Nr. 2, E-33).
 *
 *   adressabgleich           ein Lauf: alle Anschriften, die an einem Stichtag gelten
 *   adressabgleich_ergebnis  je Anschrift eines Laufs das Ergebnis, die Vorschläge und die
 *                            Entscheidung eines Menschen („übernommen“ oder „so lassen“)
 *
 * Fundus ändert hier nie selbst eine Anschrift. Übernommen wird ein Vorschlag als Korrektur der
 * Anschrift mit Begründung „Adressabgleich“ (im Änderungsprotokoll); hier steht nur, dass und
 * von wem entschieden wurde.
 *
 * Der Fingerabdruck hält fest, wie die Anschrift beim Abgleich aussah. „So lassen“ gilt nur,
 * solange sie sich nicht ändert: Beim nächsten Lauf wird eine Anschrift mit gleichem
 * Fingerabdruck nicht erneut vorgelegt, eine geänderte schon (18.7).
 *
 * Bezug ist der Anker der Anschrift (wird nie gelöscht). Die Zeile des Zustands steht nur als
 * Zahl daneben, weil ein Zustand beim Ersetzen späterer Einträge (Folgezustaende) entfallen kann.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement(<<<'SQL'
            CREATE TABLE adressabgleich (
                id               bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                stichtag         date        NOT NULL,
                anzahl           integer     NOT NULL CHECK (anzahl >= 0),   -- Anschriften, die am Stichtag gelten
                gestartet_von    bigint      NOT NULL REFERENCES users (id),
                gestartet_am     timestamptz NOT NULL DEFAULT now(),
                abgeschlossen_am timestamptz
            )
        SQL);
        // Höchstens ein Lauf zur gleichen Zeit; ein offener wird fortgesetzt statt neu begonnen.
        DB::statement('CREATE UNIQUE INDEX adressabgleich_ein_offener ON adressabgleich ((true)) WHERE abgeschlossen_am IS NULL');

        DB::statement(<<<'SQL'
            CREATE TABLE adressabgleich_ergebnis (
                id                   bigint      GENERATED ALWAYS AS IDENTITY PRIMARY KEY,
                adressabgleich_id    bigint      NOT NULL REFERENCES adressabgleich (id),
                anschrift_id         bigint      NOT NULL REFERENCES anschrift (id),
                anschrift_zustand_id bigint      NOT NULL,
                fingerabdruck        text        NOT NULL CHECK (fingerabdruck ~ '^[0-9a-f]{32}$'),
                ergebnis             text        NOT NULL CHECK (ergebnis IN ('bestaetigt', 'sicher_abweichend', 'unsicher', 'nicht_gefunden', 'nicht_geprueft')),
                aehnlichkeit         smallint    NOT NULL CHECK (aehnlichkeit BETWEEN 0 AND 100),
                vorschlaege          jsonb       NOT NULL DEFAULT '[]' CHECK (jsonb_typeof(vorschlaege) = 'array'),
                entscheidung         text        CHECK (entscheidung IN ('uebernommen', 'so_lassen')),
                entschieden_von      bigint      REFERENCES users (id),
                entschieden_am       timestamptz,
                CONSTRAINT adressabgleich_ergebnis_einmal UNIQUE (adressabgleich_id, anschrift_id),
                CONSTRAINT adressabgleich_ergebnis_entscheidung CHECK (
                    (entscheidung IS NULL AND entschieden_von IS NULL AND entschieden_am IS NULL)
                    OR (entscheidung IS NOT NULL AND entschieden_von IS NOT NULL AND entschieden_am IS NOT NULL)),
                -- Übernehmen geht nur, wo es einen Vorschlag gibt
                CONSTRAINT adressabgleich_ergebnis_uebernehmen_mit_vorschlag CHECK (
                    entscheidung IS DISTINCT FROM 'uebernommen' OR ergebnis IN ('sicher_abweichend', 'unsicher'))
            )
        SQL);
        DB::statement('CREATE INDEX adressabgleich_ergebnis_anschrift_index ON adressabgleich_ergebnis (anschrift_id)');

        // Ergebnisse sind Nachweise: nicht löschen, nicht umschreiben, nur einmal entscheiden.
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION adressabgleich_schuetzen() RETURNS trigger
            LANGUAGE plpgsql
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    RAISE EXCEPTION 'Ergebnisse des Adressabgleichs werden nicht gelöscht.' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_TABLE_NAME = 'adressabgleich' THEN
                    IF (NEW.stichtag, NEW.anzahl, NEW.gestartet_von, NEW.gestartet_am) IS DISTINCT FROM (OLD.stichtag, OLD.anzahl, OLD.gestartet_von, OLD.gestartet_am)
                       OR OLD.abgeschlossen_am IS NOT NULL THEN
                        RAISE EXCEPTION 'Ein Lauf des Adressabgleichs lässt sich nur einmal abschließen.' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF (NEW.adressabgleich_id, NEW.anschrift_id, NEW.anschrift_zustand_id, NEW.fingerabdruck, NEW.ergebnis, NEW.aehnlichkeit, NEW.vorschlaege)
                   IS DISTINCT FROM
                   (OLD.adressabgleich_id, OLD.anschrift_id, OLD.anschrift_zustand_id, OLD.fingerabdruck, OLD.ergebnis, OLD.aehnlichkeit, OLD.vorschlaege) THEN
                    RAISE EXCEPTION 'Das Ergebnis des Adressabgleichs lässt sich nicht umschreiben.' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.entscheidung IS NOT NULL THEN
                    RAISE EXCEPTION 'Über diese Anschrift ist schon entschieden (%).', OLD.entscheidung USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END
            $$;

            CREATE TRIGGER adressabgleich_schuetzen
                BEFORE UPDATE OR DELETE ON adressabgleich
                FOR EACH ROW EXECUTE FUNCTION adressabgleich_schuetzen();
            CREATE TRIGGER adressabgleich_ergebnis_schuetzen
                BEFORE UPDATE OR DELETE ON adressabgleich_ergebnis
                FOR EACH ROW EXECUTE FUNCTION adressabgleich_schuetzen();
        SQL);

        Protokoll::fuehren('adressabgleich');
        Protokoll::fuehren('adressabgleich_ergebnis');
        Rechte::schreiben('adressabgleich', 'adressabgleich_ergebnis');
    }
};

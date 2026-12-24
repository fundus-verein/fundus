<?php

declare(strict_types=1);

use App\Support\Datenbank\Rechte;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Eigenes Adressverzeichnis statt Photon (Fachkonzept 18.7, E-55; 30.11.2026).
 *
 *   adressverzeichnis            eine Zeile: welcher Bestand gilt (A oder B), Stand, Umfang und der letzte Ladelauf
 *   adressverzeichnis_strasse    je Postleitzahl, Ort, Ortsteil und Straße eine Zeile mit allen bekannten Hausnummern,
 *                                aufgeteilt in die Bestände A und B (Partitionen _a und _b)
 *   adressverzeichnis_ladung     Zwischentabelle beim Laden: ein Haus oder eine Straße je Zeile, danach leer
 *
 * Bundesweit aus dem OpenStreetMap-Auszug (Photon-Dump), gemessen 1,66 Mio. Straßen und 20 Mio. Hausnummern, rund
 * 300 MB. Keine Koordinaten: Fundus braucht nur „gibt es das?“ und „was passt stattdessen?“.
 *
 * Laden ohne Unterbrechung (E-55): Der Ladebefehl füllt den Bestand, der gerade nicht gilt, und schaltet dann in einer
 * Zeile um. Die Anwendung darf darum anfügen und lesen; leeren und auswerten (TRUNCATE, ANALYZE) darf sie nicht selbst
 * (E-06), sondern nur über die zwei Funktionen unten, die als Eigentümer laufen.
 *
 * Referenzdaten, keine Fachdaten: kein Änderungsprotokoll (jede Ladung ersetzt Millionen Zeilen), nicht in der
 * Datensicherung (jederzeit neu ladbar, fundus-sichern.sh).
 *
 * pg_trgm muss als Erweiterung vorhanden sein (docker/postgres/rollen.sql, bei Updates fundus:erststart): Die
 * Anwendung findet damit Tippfehler auch bundesweit, nicht nur unter den Straßen einer Postleitzahl.
 *
 * Der Schlüssel (adressverzeichnis_schluessel) macht Schreibweisen vergleichbar: klein, Umlaute ausgeschrieben, „Str.“
 * als „strasse“, ohne Leerzeichen, Bindestriche und Satzzeichen. „Trützschler Straße“, „Trützschler-Str.“ und
 * „Trützschlerstraße“ ergeben alle „truetzschlerstrasse“. Gespeichert als erzeugte Spalte, weil die Suche ohne
 * Postleitzahl sonst jede Zeile umrechnen müsste (gemessen 1,6 s statt 2 ms). Anfragen gehen durch dieselbe Funktion.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE FUNCTION adressverzeichnis_schluessel(text) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE
            RETURN regexp_replace(
                regexp_replace(
                    translate(replace(replace(replace(replace(lower(coalesce($1, '')), 'ä', 'ae'), 'ö', 'oe'), 'ü', 'ue'), 'ß', 'ss'),
                              'àáâãåçèéêëìíîïñòóôõøùúûýÿ', 'aaaaaceeeeiiiinooooouuuyy'),
                    'str(\.|asse)?(?=[\s\-.]|$)', 'strasse', 'g'),
                '[^a-z0-9]', '', 'g');

            COMMENT ON FUNCTION adressverzeichnis_schluessel(text) IS 'Adressen: Vergleichsschlüssel für Straßen- und Ortsnamen (E-55)';

            CREATE TABLE adressverzeichnis (
                id           smallint    PRIMARY KEY CHECK (id = 1),
                aktiv        char(1)     CHECK (aktiv IN ('a', 'b')),   -- leer: noch nichts geladen
                quelle       text,
                stand        date,                                      -- Stand der Kartendaten laut Quelle
                geladen_am   timestamptz,
                strassen     integer     NOT NULL DEFAULT 0 CHECK (strassen >= 0),
                hausnummern  integer     NOT NULL DEFAULT 0 CHECK (hausnummern >= 0),
                -- Ladelauf für die Anzeige in der Verwaltung: seit wann er läuft, wie weit er ist, woran er zuletzt scheiterte
                lauf_seit    timestamptz,
                lauf_zeilen  bigint      NOT NULL DEFAULT 0 CHECK (lauf_zeilen >= 0),
                lauf_fehler  text,
                lauf_fehler_am timestamptz,
                CHECK ((aktiv IS NULL) = (geladen_am IS NULL)),
                CHECK ((lauf_fehler IS NULL) = (lauf_fehler_am IS NULL))
            );
            COMMENT ON TABLE adressverzeichnis IS 'Adressen: welcher Bestand des Adressverzeichnisses gilt, Stand und Umfang (E-55)';
            INSERT INTO adressverzeichnis (id) VALUES (1);

            CREATE TABLE adressverzeichnis_strasse (
                bestand          char(1) NOT NULL CHECK (bestand IN ('a', 'b')),
                plz              text    NOT NULL CHECK (plz ~ '^[0-9]{5}$'),
                ort              text    NOT NULL,
                ortsteil         text,
                name             text    NOT NULL,
                hausnummern      text    NOT NULL DEFAULT '',   -- „1,2,3,5a,38/1“, klein und ohne Leerzeichen
                schluessel       text    GENERATED ALWAYS AS (adressverzeichnis_schluessel(name)) STORED,
                ort_schluessel   text    GENERATED ALWAYS AS (adressverzeichnis_schluessel(ort)) STORED,
                teil_schluessel  text    GENERATED ALWAYS AS (adressverzeichnis_schluessel(ortsteil)) STORED
            ) PARTITION BY LIST (bestand);
            COMMENT ON TABLE adressverzeichnis_strasse IS 'Adressen: Straßen mit Hausnummern je Postleitzahl und Ort aus OpenStreetMap (E-55)';
            CREATE TABLE adressverzeichnis_strasse_a PARTITION OF adressverzeichnis_strasse FOR VALUES IN ('a');
            CREATE TABLE adressverzeichnis_strasse_b PARTITION OF adressverzeichnis_strasse FOR VALUES IN ('b');
            COMMENT ON TABLE adressverzeichnis_strasse_a IS 'Adressen: Bestand A des Adressverzeichnisses (E-55)';
            COMMENT ON TABLE adressverzeichnis_strasse_b IS 'Adressen: Bestand B des Adressverzeichnisses (E-55)';

            -- Gleichheit und Präfix („trützschl…“) über denselben Index; text_pattern_ops, damit LIKE 'x%' ihn nutzt
            CREATE INDEX adressverzeichnis_strasse_schluessel ON adressverzeichnis_strasse (bestand, schluessel text_pattern_ops);
            CREATE INDEX adressverzeichnis_strasse_ort ON adressverzeichnis_strasse (bestand, ort_schluessel text_pattern_ops);
            CREATE INDEX adressverzeichnis_strasse_plz ON adressverzeichnis_strasse (bestand, plz);
            -- Ortsteil statt Ort erfasst („Neckarau“ statt „Mannheim“)
            CREATE INDEX adressverzeichnis_strasse_ortsteil ON adressverzeichnis_strasse (bestand, teil_schluessel);
            -- Tippfehler ohne Postleitzahl („Trutzschlerstr“, „Manheim“): Trigramme (pg_trgm, legt fundus:erststart an).
            -- GIN kennt keine Spalte „bestand“; die Partitionen trennen die Bestände ohnehin. Gemessen bundesweit:
            -- 53 MB und 29 MB, Straße bundesweit 150–270 ms, Ort 65 ms.
            CREATE INDEX adressverzeichnis_strasse_schluessel_trgm ON adressverzeichnis_strasse USING gin (schluessel public.gin_trgm_ops);
            CREATE INDEX adressverzeichnis_strasse_ort_trgm ON adressverzeichnis_strasse USING gin (ort_schluessel public.gin_trgm_ops);

            CREATE UNLOGGED TABLE adressverzeichnis_ladung (
                plz         text NOT NULL,
                ort         text NOT NULL,
                ortsteil    text,
                strasse     text NOT NULL,
                hausnummer  text
            );
            COMMENT ON TABLE adressverzeichnis_ladung IS 'Adressen: Zwischenstand beim Laden des Adressverzeichnisses, danach leer (E-55)';

            -- Leeren als Eigentümer: den Bestand, der gerade nicht gilt, und die Zwischentabelle
            CREATE FUNCTION adressverzeichnis_leeren(p_bestand char) RETURNS void
            LANGUAGE plpgsql SECURITY DEFINER
            SET search_path = fundus, public
            AS $$
            BEGIN
                IF p_bestand = 'a' THEN
                    TRUNCATE adressverzeichnis_strasse_a;
                ELSIF p_bestand = 'b' THEN
                    TRUNCATE adressverzeichnis_strasse_b;
                ELSIF p_bestand IS NOT NULL THEN
                    RAISE EXCEPTION 'Unbekannter Bestand: %', p_bestand USING ERRCODE = 'check_violation';
                END IF;
                IF p_bestand = (SELECT aktiv FROM adressverzeichnis WHERE id = 1) THEN
                    RAISE EXCEPTION 'Der geltende Bestand wird nicht geleert.' USING ERRCODE = 'check_violation';
                END IF;
                TRUNCATE adressverzeichnis_ladung;
            END
            $$;
            REVOKE ALL ON FUNCTION adressverzeichnis_leeren(char) FROM PUBLIC;

            -- Statistik nach dem Laden, damit PostgreSQL die Indizes nimmt (E-06: die Anwendung hat kein ANALYZE)
            CREATE FUNCTION adressverzeichnis_auswerten() RETURNS void
            LANGUAGE plpgsql SECURITY DEFINER
            SET search_path = fundus, public
            AS $$
            BEGIN
                ANALYZE adressverzeichnis_strasse;
            END
            $$;
            REVOKE ALL ON FUNCTION adressverzeichnis_auswerten() FROM PUBLIC;
        SQL);

        DB::statement('GRANT EXECUTE ON FUNCTION adressverzeichnis_leeren(char), adressverzeichnis_auswerten() TO '.Rechte::ANWENDUNG);
        Rechte::fortfuehren('adressverzeichnis');
        Rechte::anfuegen('adressverzeichnis_strasse', 'adressverzeichnis_ladung');
        // Lesen über die Gesamttabelle; die Bestände selbst brauchen nur ein Leserecht, damit nichts unsichtbar ist
        Rechte::lesen('adressverzeichnis_strasse_a', 'adressverzeichnis_strasse_b');
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP FUNCTION adressverzeichnis_auswerten();
            DROP FUNCTION adressverzeichnis_leeren(char);
            DROP TABLE adressverzeichnis_ladung;
            DROP TABLE adressverzeichnis_strasse;
            DROP TABLE adressverzeichnis;
            DROP FUNCTION adressverzeichnis_schluessel(text);
        SQL);
    }
};
